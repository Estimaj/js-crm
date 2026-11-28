<?php

namespace Database\Seeders;

use App\Models\Supplier;
use Illuminate\Database\Seeder;

/**
 * Nine Suppliers with European Portuguese names. Called by DemoSeeder.
 */
class SuppliersDemoSeeder extends Seeder
{
    /** @var list<array{name: string, phone: string, email: string, nif: string}> */
    private const SUPPLIERS = [
        ['name' => 'Cosmética Lusitana, Lda.', 'phone' => '211234501', 'email' => 'encomendas@cosmeticalusitana.example', 'nif' => '501234560'],
        ['name' => 'Distribuidora Beleza do Norte', 'phone' => '222345602', 'email' => 'geral@belezadonorte.example', 'nif' => '502567732'],
        ['name' => 'Capilar Ibérica, S.A.', 'phone' => '213456703', 'email' => 'vendas@capilaribericia.example', 'nif' => '503890669'],
        ['name' => 'Casa do Cabeleireiro', 'phone' => '214567804', 'email' => 'loja@casadocabeleireiro.example', 'nif' => '504123947'],
        ['name' => 'Tintas e Reflexos, Lda.', 'phone' => '253678905', 'email' => 'pedidos@tintasereflexos.example', 'nif' => '505456109'],
        ['name' => 'Estética Profissional do Tejo', 'phone' => '243789006', 'email' => 'apoio@esteticadotejo.example', 'nif' => '506789470'],
        ['name' => 'Grossista Atlântico de Cosmética', 'phone' => '291890107', 'email' => 'comercial@atlanticocosmetica.example', 'nif' => '507321677'],
        ['name' => 'Salão Pronto, Lda.', 'phone' => '212901208', 'email' => 'info@salaopronto.example', 'nif' => '508654998'],
        ['name' => 'Papelaria e Consumíveis Mondego', 'phone' => '239012309', 'email' => 'mondego@consumiveis.example', 'nif' => '509987184'],
    ];

    public function run(): void
    {
        foreach (self::SUPPLIERS as $supplier) {
            Supplier::create($supplier);
        }
    }
}
