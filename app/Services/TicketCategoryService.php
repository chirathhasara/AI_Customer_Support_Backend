<?php

namespace App\Services;

use App\Models\Company;
use App\Models\TicketCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class TicketCategoryService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @return Collection<int, TicketCategory>
     */
    public function list(Company $company, bool $onlyActive = false): Collection
    {
        return TicketCategory::forCompany($company)
            ->when($onlyActive, fn ($q) => $q->where('is_active', true))
            ->orderBy('name')
            ->get();
    }

    /**
     * @param  array{name: string, description?: string|null, is_active?: bool}  $data
     */
    public function create(Company $company, User $actor, array $data): TicketCategory
    {
        $exists = TicketCategory::forCompany($company)
            ->where('name', $data['name'])
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'name' => ['A category with this name already exists.'],
            ]);
        }

        $category = TicketCategory::create([
            'company_id' => $company->id,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'is_active' => $data['is_active'] ?? true,
        ]);

        $this->auditLogger->log($company, $actor, 'category.created', $category, [
            'name' => $category->name,
        ]);

        return $category;
    }

    /**
     * @param  array{name?: string, description?: string|null, is_active?: bool}  $data
     */
    public function update(Company $company, TicketCategory $category, User $actor, array $data): TicketCategory
    {
        if (isset($data['name'])) {
            $duplicate = TicketCategory::forCompany($company)
                ->where('name', $data['name'])
                ->where('id', '!=', $category->id)
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'name' => ['A category with this name already exists.'],
                ]);
            }
        }

        $category->update($data);

        $this->auditLogger->log($company, $actor, 'category.updated', $category, [
            'name' => $category->name,
            'is_active' => $category->is_active,
        ]);

        return $category->fresh();
    }

    public function delete(Company $company, TicketCategory $category, User $actor): void
    {
        $name = $category->name;
        $category->delete();

        $this->auditLogger->log($company, $actor, 'category.deleted', null, [
            'category_id' => $category->id,
            'name' => $name,
        ]);
    }
}
