<?php

namespace App\Providers;

use App\Models\CateringDailyRecord;
use App\Models\ConferenceRecord;
use App\Models\CorrectionRequest;
use App\Models\HospitalityRecord;
use App\Models\HousekeepingDailyRecord;
use App\Models\PricingConfiguration;
use App\Models\User;
use App\Policies\CateringRecordPolicy;
use App\Policies\ConferenceRecordPolicy;
use App\Policies\CorrectionRequestPolicy;
use App\Policies\HospitalityRecordPolicy;
use App\Policies\HousekeepingRecordPolicy;
use App\Policies\PricingConfigurationPolicy;
use App\Services\Auth\ResolvedRoleCentre;
use App\Services\Auth\RoleCentreResolver;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Short, stable type names for polymorphic links (audit log, corrections).
        Relation::morphMap([
            'catering' => CateringDailyRecord::class,
            'housekeeping' => HousekeepingDailyRecord::class,
            'hospitality' => HospitalityRecord::class,
            'conference' => ConferenceRecord::class,
            'pricing' => PricingConfiguration::class,
        ]);

        Gate::policy(CateringDailyRecord::class, CateringRecordPolicy::class);
        Gate::policy(HousekeepingDailyRecord::class, HousekeepingRecordPolicy::class);
        Gate::policy(HospitalityRecord::class, HospitalityRecordPolicy::class);
        Gate::policy(ConferenceRecord::class, ConferenceRecordPolicy::class);
        Gate::policy(CorrectionRequest::class, CorrectionRequestPolicy::class);
        Gate::policy(PricingConfiguration::class, PricingConfigurationPolicy::class);

        // Permission keys (e.g. "catering.enter") are checked against the
        // user's resolved Role Centre, so @can('catering.enter') and
        // $user->can(...) work. Super admins hold every permission. Policy
        // abilities (no dot) are left to the policies.
        Gate::before(function (User $user, string $ability) {
            if (! str_contains($ability, '.')) {
                return null;
            }

            $resolved = app()->bound(ResolvedRoleCentre::class) && auth()->id() === $user->id
                ? app(ResolvedRoleCentre::class)
                : app(RoleCentreResolver::class)->resolve($user);

            return $resolved?->can($ability) ? true : null;
        });

        Paginator::defaultView('components.pagination');
    }
}
