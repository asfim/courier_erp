<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Organization\Http\Requests\StoreCompanyRequest;
use App\Modules\Organization\Http\Requests\UpdateCompanyRequest;
use App\Modules\Organization\Models\Company;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class CompanyController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Company::class);
        $user = $request->user();

        $companies = Company::query()
            ->when(! $user->isSuperAdmin(), fn ($q) => $q->where('id', $user->company_id ?? -1))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.$request->string('search')->toString().'%';
                $q->where(fn ($sub) => $sub->where('name', 'like', $term)->orWhere('code', 'like', $term)->orWhere('email', 'like', $term));
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->withCount(['branches', 'users'])
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('modules.organization.companies.index', compact('companies'));
    }

    public function create(): View
    {
        $this->authorize('create', Company::class);

        return view('modules.organization.companies.create');
    }

    public function store(StoreCompanyRequest $request): RedirectResponse|JsonResponse
    {
        $this->authorize('create', Company::class);
        $data = $request->validated();

        if ($request->hasFile('logo')) {
            $data['logo_path'] = $request->file('logo')->store('companies/logos', 'public');
        }

        $company = Company::create($data);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => "Company {$company->name} created successfully.",
                'company' => [
                    'id' => $company->id,
                    'name' => $company->name,
                    'code' => $company->code,
                    'status' => $company->status,
                ],
            ], 201);
        }

        return $this->safeRedirect($request, route('companies.show', $company))
            ->with('success', "Company {$company->name} created successfully.");
    }

    public function show(Request $request, Company $company): View|JsonResponse
    {
        $this->authorize('view', $company);

        if ($request->expectsJson()) {
            return response()->json([
                'company' => [
                    'id' => $company->id,
                    'name' => $company->name,
                    'code' => $company->code,
                    'phone' => $company->phone,
                    'email' => $company->email,
                    'website' => $company->website,
                    'registration_number' => $company->registration_number,
                    'tax_number' => $company->tax_number,
                    'currency' => $company->currency,
                    'timezone' => $company->timezone,
                    'status' => $company->status,
                    'address' => $company->address,
                ],
            ]);
        }

        $company->loadCount(['branches', 'departments', 'users']);
        $branches = $company->branches()->with('manager:id,name')->orderBy('name')->paginate(10);

        return view('modules.organization.companies.show', compact('company', 'branches'));
    }

    public function edit(Company $company): View
    {
        $this->authorize('update', $company);

        return view('modules.organization.companies.edit', compact('company'));
    }

    public function update(UpdateCompanyRequest $request, Company $company): RedirectResponse|JsonResponse
    {
        $this->authorize('update', $company);
        $data = $request->validated();

        if ($request->hasFile('logo')) {
            if ($company->logo_path) {
                Storage::disk('public')->delete($company->logo_path);
            }
            $data['logo_path'] = $request->file('logo')->store('companies/logos', 'public');
        }

        $company->update($data);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => "Company {$company->name} updated successfully.",
                'company' => [
                    'id' => $company->id,
                    'name' => $company->name,
                    'code' => $company->code,
                    'status' => $company->status,
                ],
            ]);
        }

        return $this->safeRedirect($request, route('companies.show', $company))
            ->with('success', "Company {$company->name} updated successfully.");
    }

    public function destroy(Request $request, Company $company): RedirectResponse|JsonResponse
    {
        $this->authorize('delete', $company);
        $company->delete();

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Company archived successfully.']);
        }

        return $this->safeRedirect($request, route('companies.index'))
            ->with('success', 'Company archived successfully.');
    }
}
