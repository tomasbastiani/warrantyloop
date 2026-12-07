<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\ProblemCategory;
use App\Models\StaffUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BrandProvisioner
{
    /**
     * Creates a brand with its default settings, problem categories and owner.
     *
     * @return array{brand:Brand, owner:StaffUser}
     */
    public function create(array $brandData, array $ownerData): array
    {
        return DB::transaction(function () use ($brandData, $ownerData) {
            $slug = $brandData['slug'] ?? Str::slug($brandData['name']);
            $brand = Brand::create(array_merge([
                'slug' => $this->uniqueSlug($slug),
                'warranty_terms_text' => 'La garantía cubre defectos de fabricación desde la fecha de compra y durante el plazo indicado para cada producto. No cubre el desgaste normal, el mal uso ni las reparaciones realizadas fuera de los service técnicos autorizados.',
                'privacy_text' => 'Acepto que '.$brandData['name'].' use mis datos para gestionar la garantía de mis productos, reclamos y avisos de seguridad. Puedo ver, descargar y eliminar mis datos cuando quiera desde mi perfil.',
                'marketing_consent_text' => 'Quiero recibir novedades, promociones y lanzamientos de '.$brandData['name'].'.',
            ], array_filter($brandData, fn ($v) => $v !== null), ['slug' => $this->uniqueSlug($slug)]));

            foreach (ProblemCategory::DEFAULTS as $i => $label) {
                ProblemCategory::create(['brand_id' => $brand->id, 'label' => $label, 'sort_order' => $i + 1]);
            }

            $owner = StaffUser::create([
                'brand_id' => $brand->id,
                'name' => $ownerData['name'],
                'email' => mb_strtolower($ownerData['email']),
                'password' => $ownerData['password'],
                'role' => StaffUser::ROLE_OWNER,
                'is_active' => true,
            ]);

            return ['brand' => $brand, 'owner' => $owner];
        });
    }

    private function uniqueSlug(string $slug): string
    {
        $slug = Str::slug($slug) ?: Str::random(8);
        $candidate = $slug;
        $i = 2;
        while (Brand::where('slug', $candidate)->exists()) {
            $candidate = $slug.'-'.$i++;
        }

        return $candidate;
    }
}
