<?php

namespace Tests\Feature\Orders;

use Laravel\Sanctum\Sanctum;

/** PUT /api/cart/{id}: the stock answer tells how many MORE fit next to the cart. */
class CartStockLimitTest extends OrderTestCase
{
    private function add(int $option_id, int $qty)
    {
        return $this->putJson('/api/cart/' . $option_id, ['modification_id' => $option_id, 'quantity' => $qty]);
    }

    public function test_adding_over_stock_reports_what_is_already_in_the_cart(): void
    {
        $buyer = $this->user();
        Sanctum::actingAs($buyer);
        $p = $this->product(50, 2);

        $this->add($p['option_id'], 2)->assertOk();

        $this->add($p['option_id'], 1)->assertStatus(400)
            ->assertJson(['code' => 'not_enough_stock', 'available' => 2, 'in_cart' => 2, 'can_add' => 0]);
    }

    public function test_partial_room_left(): void
    {
        Sanctum::actingAs($this->user());
        $p = $this->product(50, 3);

        $this->add($p['option_id'], 1)->assertOk();
        $this->add($p['option_id'], 5)->assertStatus(400)->assertJson(['in_cart' => 1, 'can_add' => 2]);
        $this->add($p['option_id'], 2)->assertOk();
    }

    public function test_empty_cart_over_stock(): void
    {
        Sanctum::actingAs($this->user());
        $p = $this->product(50, 2);
        $this->add($p['option_id'], 3)->assertStatus(400)->assertJson(['available' => 2, 'in_cart' => 0, 'can_add' => 2]);
    }
}
