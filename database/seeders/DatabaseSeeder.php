<?php

namespace Database\Seeders;

// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Database\Seeders\SuperAdminRoleSeeder;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            SuperAdminRoleSeeder::class,
            PermissionSeeder::class,
            AssignSuperAdminPermissionsSeeder::class,
            AssignAdminPermissionsSeeder::class,
            AssignClientPermissionsSeeder::class,
            AssignAdminPrestationPermissionsSeeder::class,
            AssignAdminRdvPermissionsSeeder::class,
            AssignGestionnairePrestationPermissionsSeeder::class,
            AssignGestionnaireRdvPermissionsSeeder::class,
            AssignGestionnaireAccueilPermissionsSeeder::class,
            SuperAdminUserSeeder::class,
            FaqCategorySeeder::class,
            FaqSeeder::class,
            JourFerieSeeder::class,
            MotifTraitementSeeder::class,
            DocumentRequisSeeder::class,
            TypeProduitSeeder::class,
            ProduitSeeder::class,
            ProduitGarantieSeeder::class,
            CategoryTypePrestationSeeder::class,
            TypePrestationSeeder::class,
            DefaultGroupNotifSeeder::class,
            YakoAgenceSeeder::class,
            SecurityQuestionSeeder::class,
            AssignNonTechPrestationsToAllProductsSeeder::class
        ]);
    }
}