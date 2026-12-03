<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminOrderTest extends TestCase
{
    use RefreshDatabase, CreateBaseData;

    /** Crea un pedido de 3 unidades de un producto y descuenta el stock como haría el checkout. */
    private function makeOrder(string $status = 'pendiente'): Order
    {
        $user = User::where('email', 'test@geekzone.com')->first() ?? $this->createNormalUser();
        [$cat] = $this->createCategoriesForTest();
        $product = $this->createProductsForTest($cat->id)[0];
        $product->update(['stock' => 7]); // 10 - 3 vendidos

        $order = Order::create(['user_id' => $user->id, 'status' => $status, 'total' => 89.97]);
        OrderDetail::create(['order_id' => $order->id, 'product_id' => $product->id, 'quantity' => 3, 'price' => 29.99]);

        return $order;
    }

    public function test_list_requires_admin(): void
    {
        $this->getJson('/api/admin/pedidos')->assertStatus(401);
        $this->getJson('/api/admin/pedidos', $this->loginAsUser())->assertStatus(403);
    }

    public function test_admin_lists_orders_and_filters_by_status(): void
    {
        $this->makeOrder('enviado');
        $headers = $this->loginAsAdmin();

        $this->getJson('/api/admin/pedidos', $headers)->assertOk()->assertJsonPath('data.total', 1);
        $this->getJson('/api/admin/pedidos?status=pendiente', $headers)->assertOk()->assertJsonPath('data.total', 0);
        $this->getJson('/api/admin/pedidos?status=enviado', $headers)->assertOk()->assertJsonPath('data.total', 1);
    }

    public function test_admin_changes_status(): void
    {
        $order = $this->makeOrder();
        $headers = $this->loginAsAdmin();

        $this->putJson("/api/admin/pedidos/{$order->id}/estado", ['status' => 'enviado'], $headers)
            ->assertOk()
            ->assertJsonPath('data.order.status', 'enviado');

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'enviado']);
    }

    public function test_normal_user_cannot_change_status(): void
    {
        $headers = $this->loginAsUser();
        $order = $this->makeOrder();

        $this->putJson("/api/admin/pedidos/{$order->id}/estado", ['status' => 'enviado'], $headers)
            ->assertStatus(403);
    }

    public function test_invalid_status_rejected(): void
    {
        $order = $this->makeOrder();

        $this->putJson("/api/admin/pedidos/{$order->id}/estado", ['status' => 'volando'], $this->loginAsAdmin())
            ->assertStatus(422);
    }

    public function test_unknown_order_returns_404(): void
    {
        $this->putJson('/api/admin/pedidos/9999/estado', ['status' => 'enviado'], $this->loginAsAdmin())
            ->assertStatus(404);
    }

    public function test_cancel_restores_stock(): void
    {
        $order = $this->makeOrder();
        $headers = $this->loginAsAdmin();

        $this->putJson("/api/admin/pedidos/{$order->id}/estado", ['status' => 'cancelado'], $headers)->assertOk();

        $this->assertSame(10, Product::first()->stock);
    }

    public function test_final_states_cannot_change_and_stock_not_restored_twice(): void
    {
        $order = $this->makeOrder();
        $headers = $this->loginAsAdmin();

        $this->putJson("/api/admin/pedidos/{$order->id}/estado", ['status' => 'cancelado'], $headers)->assertOk();
        $this->putJson("/api/admin/pedidos/{$order->id}/estado", ['status' => 'cancelado'], $headers)->assertStatus(409);
        $this->putJson("/api/admin/pedidos/{$order->id}/estado", ['status' => 'pendiente'], $headers)->assertStatus(409);

        $this->assertSame(10, Product::first()->stock);
    }

    public function test_delivered_order_is_final(): void
    {
        $order = $this->makeOrder('entregado');

        $this->putJson("/api/admin/pedidos/{$order->id}/estado", ['status' => 'cancelado'], $this->loginAsAdmin())
            ->assertStatus(409);
    }

    public function test_cancelled_orders_are_excluded_from_dashboard_stats(): void
    {
        $order = $this->makeOrder('enviado');
        $cancelled = Order::create(['user_id' => $order->user_id, 'status' => 'cancelado', 'total' => 500]);
        OrderDetail::create(['order_id' => $cancelled->id, 'product_id' => $order->details()->first()->product_id, 'quantity' => 10, 'price' => 50]);
        $headers = $this->loginAsAdmin();

        $this->getJson('/api/admin/dashboard/resumen', $headers)
            ->assertOk()
            ->assertJsonPath('data.ingresos_totales', 89.97);

        $top = $this->getJson('/api/admin/dashboard/top-productos', $headers)->assertOk()->json('data.top_productos');
        $this->assertEquals(3, $top[0]['total_vendido']);

        $this->getJson('/api/admin/dashboard/pedidos-por-cliente', $headers)
            ->assertOk()
            ->assertJsonPath('data.pedidos_por_cliente.0.numero_pedidos', 1);
    }
}
