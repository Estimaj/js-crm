<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;

/**
 * Eighteen Products with a package size and cost. Stock is not set here:
 * it changes only through Stock movements (ADR 0003), so every Product
 * starts at zero. Quantities and money are in thousandths (ADR 0002).
 * Called by DemoSeeder.
 */
class ProductsDemoSeeder extends Seeder
{
    /** @var list<array{string, string, int, int, int}> name, unit, package content, package cost (€), minimum */
    private const PRODUCTS = [
        ['Coloração 5.0 Castanho Claro', 'g', 60, 6, 120],
        ['Coloração 6.0 Louro Escuro', 'g', 60, 6, 120],
        ['Coloração 7.0 Louro', 'g', 60, 6, 120],
        ['Coloração 8.1 Louro Claro Acinzentado', 'g', 60, 7, 60],
        ['Coloração 1.0 Preto', 'g', 60, 6, 60],
        ['Descolorante em Pó', 'g', 500, 18, 500],
        ['Oxidante 20 Volumes', 'ml', 1000, 7, 1000],
        ['Oxidante 30 Volumes', 'ml', 1000, 7, 1000],
        ['Oxidante 40 Volumes', 'ml', 1000, 8, 500],
        ['Champô Nutritivo', 'ml', 1000, 14, 500],
        ['Champô Anticaspa', 'ml', 1000, 16, 500],
        ['Condicionador Hidratante', 'ml', 1000, 15, 500],
        ['Máscara Reparadora', 'ml', 500, 19, 250],
        ['Tratamento de Queratina', 'ml', 250, 32, 125],
        ['Laca Fixação Forte', 'ml', 500, 9, 250],
        ['Mousse Volumizadora', 'ml', 300, 8, 150],
        ['Papel de Alumínio para Madeixas', 'unit', 100, 12, 50],
        ['Luvas de Nitrilo', 'unit', 100, 9, 100],
    ];

    public function run(): void
    {
        foreach (self::PRODUCTS as [$name, $unit, $content, $cost, $minimum]) {
            Product::create([
                'name' => $name,
                'unit' => $unit,
                'content_quantity' => $content * 1000,
                'total_cost' => $cost * 1000,
                'minimum_quantity' => $minimum * 1000,
            ]);
        }
    }
}
