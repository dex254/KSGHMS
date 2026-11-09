<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OperationalModule;
use App\Http\Controllers\Controller;
use App\Models\OperationalCategory;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CategoryController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $module = OperationalModule::tryFrom((string) $request->query('module')) ?? OperationalModule::Catering;

        return view('admin.categories.index', [
            'module' => $module,
            'categories' => OperationalCategory::for($module, false)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'module' => ['required', Rule::enum(OperationalModule::class)],
            'name' => ['required', 'string', 'max:255', Rule::unique('operational_categories')->where('module', $request->input('module'))],
            'description' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'between:0,1000'],
        ]);
        $category = OperationalCategory::create($data + ['sort_order' => 0, 'is_active' => true]);
        $this->audit->log('category_created', 'settings', $category, 'Added '.$category->module->value.' category '.$category->name);

        return back()->with('status', 'Category added.');
    }

    public function update(Request $request, OperationalCategory $category): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('operational_categories')->where('module', $category->module->value)->ignore($category)],
            'description' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'between:0,1000'],
        ]);
        $category->fill($data + ['is_active' => $request->boolean('is_active')]);
        [$old, $new] = $this->audit->diff($category);
        $category->save();
        if ($old) {
            $this->audit->log('category_updated', 'settings', $category, 'Updated category '.$category->name, $old, $new);
        }

        return back()->with('status', 'Category saved.');
    }
}
