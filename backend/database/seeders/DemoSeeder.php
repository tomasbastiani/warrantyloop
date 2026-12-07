<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\ServiceCenter;
use App\Models\StaffUser;
use App\Services\BrandProvisioner;
use Illuminate\Database\Seeder;

/**
 * Fictitious demo data (brands, people, serials and @example.com mails).
 * Local credentials only.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $provisioner = app(BrandProvisioner::class);

        ['brand' => $brand] = $provisioner->create([
            'name' => 'Herramientas Fuego Austral',
            'slug' => 'fuego-austral',
            'primary_color' => '#C2410C',
            'support_email' => 'soporte@fuegoaustral.example.com',
            'support_phone' => '0800-555-0101',
            'website' => 'https://fuegoaustral.example.com',
            'extension_offer_text' => 'Extendé tu garantía 12 meses más con el plan Fuego Austral Plus.',
            'extension_offer_url' => 'https://fuegoaustral.example.com/extension',
        ], ['name' => 'Valeria Owner', 'email' => 'owner@demo.test', 'password' => 'password']);

        $centers = $this->serviceCenters($brand);

        StaffUser::create(['brand_id' => $brand->id, 'name' => 'Sofía Soporte', 'email' => 'soporte@demo.test', 'password' => 'password', 'role' => 'support']);
        StaffUser::create(['brand_id' => $brand->id, 'name' => 'Martín Técnico Córdoba', 'email' => 'tecnico.cordoba@demo.test', 'password' => 'password', 'role' => 'technician', 'service_center_id' => $centers['Córdoba']->id]);
        StaffUser::create(['brand_id' => $brand->id, 'name' => 'Lucía Técnica CABA', 'email' => 'tecnico.caba@demo.test', 'password' => 'password', 'role' => 'technician', 'service_center_id' => $centers['CABA']->id]);

        // Second brand to check isolation.
        ['brand' => $other] = $provisioner->create([
            'name' => 'Electro Ejemplo',
            'slug' => 'electro-ejemplo',
            'primary_color' => '#1D4ED8',
            'support_email' => 'ayuda@electroejemplo.example.com',
        ], ['name' => 'Owner Electro', 'email' => 'owner@electro.test', 'password' => 'password']);
        ServiceCenter::create(['brand_id' => $other->id, 'name' => 'Service Electro Mendoza', 'city' => 'Mendoza', 'province' => 'Mendoza']);
    }

    /** @return array<string, ServiceCenter> */
    private function serviceCenters(Brand $brand): array
    {
        return [
            'CABA' => ServiceCenter::create(['brand_id' => $brand->id, 'name' => 'Service Fuego Austral CABA', 'address' => 'Av. Ejemplo 1234', 'city' => 'CABA', 'province' => 'Ciudad Autónoma de Buenos Aires', 'phone' => '011-5555-0001', 'email' => 'caba@service.example.com']),
            'Córdoba' => ServiceCenter::create(['brand_id' => $brand->id, 'name' => 'Service Fuego Austral Córdoba', 'address' => 'Bv. Ficticio 456', 'city' => 'Córdoba', 'province' => 'Córdoba', 'phone' => '0351-555-0002', 'email' => 'cordoba@service.example.com']),
            'Rosario' => ServiceCenter::create(['brand_id' => $brand->id, 'name' => 'Service Fuego Austral Rosario', 'address' => 'Calle Inventada 789', 'city' => 'Rosario', 'province' => 'Santa Fe', 'phone' => '0341-555-0003', 'email' => 'rosario@service.example.com']),
        ];
    }
}
