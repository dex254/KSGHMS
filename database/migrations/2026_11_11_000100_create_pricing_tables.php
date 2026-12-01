<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Campus-specific price lists for each operational module, and the frozen
 * pricing snapshot every operational record keeps once it is submitted.
 */
return new class extends Migration
{
    /** @var array<int, string> */
    private array $recordTables = ['catering_daily_records', 'housekeeping_daily_records', 'hospitality_records', 'conference_records'];

    public function up(): void
    {
        // One price list per campus and module, valid for a date range.
        Schema::create('pricing_configurations', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 40)->nullable()->unique();
            $table->foreignId('campus_id')->constrained();
            $table->string('module', 30);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            // draft | pending_approval | approved | active | superseded | rejected
            $table->string('status', 30)->default('draft')->index();
            $table->text('notes')->nullable();
            $table->foreignId('configured_by')->constrained('users');
            $table->foreignId('updated_by')->nullable()->constrained('users');
            $table->foreignId('submitted_by')->nullable()->constrained('users');
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('activated_by')->nullable()->constrained('users');
            $table->timestamp('activated_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('users');
            $table->timestamp('rejected_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->foreignId('replaced_by_id')->nullable()->constrained('pricing_configurations')->nullOnDelete();
            $table->timestamps();
            $table->index(['campus_id', 'module', 'status', 'effective_from'], 'pricing_lookup_index');
        });

        Schema::create('pricing_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pricing_configuration_id')->constrained()->cascadeOnDelete();
            // Pricing category, e.g. "paid_staff" or "category:12".
            $table->string('pricing_key', 60);
            $table->foreignId('category_id')->nullable()->constrained('operational_categories');
            $table->string('label');
            $table->string('unit', 30);
            $table->decimal('unit_price', 12, 2);
            $table->timestamps();
            $table->unique(['pricing_configuration_id', 'pricing_key']);
        });

        foreach ($this->recordTables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->foreignId('pricing_configuration_id')->nullable()->after('status')->constrained()->nullOnDelete();
                $table->json('pricing_snapshot')->nullable()->after('pricing_configuration_id');
                $table->decimal('projected_cost', 14, 2)->nullable()->after('pricing_snapshot');
                $table->decimal('projected_revenue', 14, 2)->nullable()->after('projected_cost');
                // Set on submission: from then on the record keeps the unit prices it was calculated with.
                $table->timestamp('prices_frozen_at')->nullable()->after('projected_revenue');
            });

            // Records submitted before pricing existed must never be priced retroactively.
            DB::table($tableName)->whereNotNull('submitted_at')->update(['prices_frozen_at' => DB::raw('submitted_at')]);
        }

        $this->grantToExistingRoles();
    }

    public function down(): void
    {
        foreach ($this->recordTables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropConstrainedForeignId('pricing_configuration_id');
                $table->dropColumn(['pricing_snapshot', 'projected_cost', 'projected_revenue', 'prices_frozen_at']);
            });
        }

        Schema::dropIfExists('pricing_items');
        Schema::dropIfExists('pricing_configurations');

        $permissionIds = DB::table('permissions')->whereIn('key', ['pricing.view', 'pricing.manage', 'pricing.approve'])->pluck('id');
        DB::table('permission_role')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permission_user')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->whereIn('id', $permissionIds)->delete();
    }

    /**
     * Installations seeded before this module get the pricing permissions
     * and navigation entry on their built-in management roles once. Fresh
     * installations receive them from the AccessControlSeeder instead.
     */
    private function grantToExistingRoles(): void
    {
        if (! DB::table('roles')->exists()) {
            return;
        }

        $permissions = [
            'pricing.view' => 'View campus pricing, price history and financial implications',
            'pricing.manage' => 'Configure campus prices and submit them for approval',
            'pricing.approve' => 'Approve, reject and activate campus prices',
        ];
        foreach ($permissions as $key => $name) {
            DB::table('permissions')->updateOrInsert(['key' => $key], ['name' => $name, 'group' => 'Pricing', 'created_at' => now(), 'updated_at' => now()]);
        }
        $ids = DB::table('permissions')->whereIn('key', array_keys($permissions))->pluck('id', 'key');

        $grants = [
            'super-admin' => ['pricing.view', 'pricing.manage', 'pricing.approve'],
            'head-of-housekeeping' => ['pricing.view', 'pricing.manage', 'pricing.approve'],
            'deputy-director-housekeeping' => ['pricing.view'],
        ];
        foreach ($grants as $roleKey => $keys) {
            $roleId = DB::table('roles')->where('key', $roleKey)->value('id');
            foreach ($roleId ? $keys : [] as $key) {
                DB::table('permission_role')->insertOrIgnore(['permission_id' => $ids[$key], 'role_id' => $roleId]);
            }
        }

        foreach (['super-administrator', 'head-of-housekeeping', 'deputy-director-housekeeping'] as $centreKey) {
            $centre = DB::table('role_centres')->where('key', $centreKey)->first();
            if (! $centre) {
                continue;
            }
            $modules = json_decode((string) $centre->modules, true) ?: [];
            if (! in_array('pricing', $modules, true)) {
                $modules[] = 'pricing';
                DB::table('role_centres')->where('id', $centre->id)->update(['modules' => json_encode(array_values($modules))]);
            }
        }
    }
};
