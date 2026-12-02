<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\Service;
use App\Models\ServiceCategory;
use Illuminate\Database\Seeder;

/**
 * Eighteen Services with a duration and price, each linked to the Products it
 * uses. A Product appears once per Service (the database enforces the pair as
 * unique). Prices and quantities are in thousandths (ADR 0002). Needs the
 * Products from ProductsDemoSeeder. Called by DemoSeeder.
 */
class ServicesDemoSeeder extends Seeder
{
    /**
     * @var list<array{string, int, int, bool, array<string, int>}>
     *                                                              name, minutes, price (€), uses colour formula, Product name => quantity in its unit
     */
    private const SERVICES = [
        ['Corte Senhora', 45, 25, false, ['Champô Nutritivo' => 20, 'Condicionador Hidratante' => 15]],
        ['Corte Homem', 30, 14, false, ['Champô Nutritivo' => 10]],
        ['Corte Criança', 25, 10, false, ['Champô Nutritivo' => 10]],
        ['Lavagem e Brushing', 40, 18, false, ['Champô Nutritivo' => 20, 'Condicionador Hidratante' => 15, 'Mousse Volumizadora' => 15]],
        ['Brushing Cabelo Comprido', 50, 22, false, ['Champô Nutritivo' => 25, 'Laca Fixação Forte' => 10]],
        ['Penteado de Festa', 60, 40, false, ['Laca Fixação Forte' => 30, 'Mousse Volumizadora' => 20]],
        ['Coloração Raiz', 75, 38, true, ['Coloração 6.0 Louro Escuro' => 60, 'Oxidante 20 Volumes' => 60]],
        ['Coloração Completa', 100, 55, true, ['Coloração 5.0 Castanho Claro' => 120, 'Oxidante 20 Volumes' => 120, 'Champô Nutritivo' => 20]],
        ['Coloração Louro', 110, 60, true, ['Coloração 7.0 Louro' => 120, 'Oxidante 30 Volumes' => 120]],
        ['Coloração Preta', 90, 50, true, ['Coloração 1.0 Preto' => 120, 'Oxidante 20 Volumes' => 120]],
        ['Madeixas', 150, 85, true, ['Descolorante em Pó' => 60, 'Oxidante 30 Volumes' => 120, 'Papel de Alumínio para Madeixas' => 20]],
        ['Tonalizante', 60, 35, true, ['Coloração 8.1 Louro Claro Acinzentado' => 60, 'Oxidante 20 Volumes' => 60]],
        ['Descoloração Global', 150, 95, false, ['Descolorante em Pó' => 100, 'Oxidante 40 Volumes' => 200, 'Luvas de Nitrilo' => 2]],
        ['Tratamento de Queratina', 120, 90, false, ['Tratamento de Queratina' => 60, 'Champô Anticaspa' => 20]],
        ['Máscara Reparadora', 30, 20, false, ['Máscara Reparadora' => 40]],
        ['Tratamento Anticaspa', 30, 22, false, ['Champô Anticaspa' => 30, 'Condicionador Hidratante' => 15]],
        ['Hidratação Profunda', 45, 28, false, ['Máscara Reparadora' => 50, 'Condicionador Hidratante' => 20]],
        ['Corte e Coloração', 140, 70, true, ['Coloração 5.0 Castanho Claro' => 120, 'Oxidante 20 Volumes' => 120, 'Luvas de Nitrilo' => 2]],
    ];

    public function run(): void
    {
        $products = Product::pluck('id', 'name');
        $category = ServiceCategory::factory()->create(['name' => 'Cabelo']);

        foreach (self::SERVICES as [$name, $minutes, $price, $usesColourFormula, $used]) {
            $service = Service::create([
                'service_category_id' => $category->id,
                'name' => $name,
                'duration_minutes' => $minutes,
                'price' => $price * 1000,
                'uses_colour_formula' => $usesColourFormula,
            ]);

            foreach ($used as $productName => $quantity) {
                $service->serviceProducts()->create([
                    'product_id' => $products[$productName],
                    'quantity' => $quantity * 1000,
                ]);
            }
        }
    }
}
