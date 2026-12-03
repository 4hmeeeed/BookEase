<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ResortPolicyRequest;
use App\Models\ResortPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Owner's house rules. Saving or deleting one refreshes the chatbot's
 * context (see AppServiceProvider), so it quotes the latest wording.
 */
class ResortPolicyController extends Controller
{
    public function index(): View
    {
        return view('admin.policies.index', [
            'policies' => ResortPolicy::ordered()->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.policies.create', [
            'policy' => new ResortPolicy([
                'is_active' => true,
                'sort_order' => (int) ResortPolicy::max('sort_order') + 1,
            ]),
        ]);
    }

    public function store(ResortPolicyRequest $request): RedirectResponse
    {
        $policy = ResortPolicy::create($request->validated());

        return redirect()->route('admin.policies.index')
            ->with('status', "“{$policy->title}” was added.");
    }

    public function edit(ResortPolicy $policy): View
    {
        return view('admin.policies.edit', ['policy' => $policy]);
    }

    public function update(ResortPolicyRequest $request, ResortPolicy $policy): RedirectResponse
    {
        $policy->update($request->validated());

        return redirect()->route('admin.policies.index')
            ->with('status', "“{$policy->title}” was updated.");
    }

    public function destroy(ResortPolicy $policy): RedirectResponse
    {
        $policy->delete();

        return redirect()->route('admin.policies.index')
            ->with('status', "“{$policy->title}” was deleted.");
    }
}
