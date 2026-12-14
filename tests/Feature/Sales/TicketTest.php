<?php

use App\Mail\SaleReceipt;
use App\Models\Customer;
use App\Models\Sale;
use Database\Seeders\SystemSeeder;
use Illuminate\Support\Facades\Mail;

/*
 * Ticket al cobrar: imprimir en la ticketera (HTML de 80/58 mm) o enviarlo por correo (opcional).
 */

beforeEach(function () {
    $this->seed(SystemSeeder::class);
    $this->branch = makeBranch('Tienda');
    $this->producto = makeProduct($this->branch, ['name' => 'Leche Gloria', 'unit_price' => 4.2, 'stock' => 20]);
    $this->cajero = staffUser('cashier', ['branch_id' => $this->branch->id]);
    $this->actingAs($this->cajero)->postJson(route('sales.store'), [
        'id_customers' => Customer::first()->id, 'payment_method' => 'cash', 'voucher' => 'ticket',
        'items' => [['id' => $this->producto->id, 'quantity' => 2]],
    ])->assertOk();
    $this->sale = Sale::sole();
});

test('el cajero imprime el ticket de su venta: detalle y total, sin desglose de IGV', function () {
    $html = $this->actingAs($this->cajero)->get(route('sales.ticket', [$this->sale, 'print' => 1, 'paper' => 58]))
        ->assertOk()->assertHeader('Cache-Control')->getContent();

    expect($html)->toContain($this->sale->voucher_number)
        ->toContain('Leche Gloria')
        ->toContain('S/ 8.40')
        ->not->toContain('IGV')
        ->not->toContain('Op. gravada')
        ->toContain('58mm')
        ->toContain('window.print()');
});

test('el desglose del IGV vuelve al ticket al activarlo', function () {
    config(['tickets.show_igv' => true]);

    $this->actingAs($this->cajero)->get(route('sales.ticket', $this->sale))
        ->assertOk()->assertSee('Op. gravada')->assertSee('IGV 18 %')->assertSee('S/ 8.40');
});

test('el ticket de otra sede no se ve', function () {
    $otroCajero = staffUser('cashier', ['branch_id' => makeBranch('Otra')->id]);

    $this->actingAs($otroCajero)->get(route('sales.ticket', $this->sale))->assertForbidden();
});

test('el ticket se envía por correo en cola y solo a un correo válido', function () {
    Mail::fake();

    $this->actingAs($this->cajero)->postJson(route('sales.email-ticket', $this->sale), ['email' => 'rosa@'])
        ->assertUnprocessable();
    $this->actingAs($this->cajero)->postJson(route('sales.email-ticket', $this->sale), ['email' => 'rosa@example.com'])
        ->assertOk();

    Mail::assertQueued(SaleReceipt::class, fn (SaleReceipt $mail) => $mail->hasTo('rosa@example.com')
        && $mail->sale->is($this->sale) && $mail->queue === 'mail');
});
