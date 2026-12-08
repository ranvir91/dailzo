<?php

namespace Tests\Feature;

use App\Models\AcquisitionGoodie;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\UserMilestoneReward;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AcquisitionGoodieSlotTest extends TestCase
{
    use RefreshDatabase;

    private function placeOrder(User $user, Product $product): Order
    {
        $this->actingAsUser($user)->postJson('/api/v1/orders', [
            'paymentMethod' => 'COD',
            'total' => 1,
            'items' => [['productId' => $product->id, 'quantity' => 1]],
        ])->assertOk();

        return Order::where('user_id', $user->id)->latest('id')->firstOrFail();
    }

    public function test_selection_only_ever_picks_an_active_goodie_from_the_matching_slot(): void
    {
        $activeSlot1 = AcquisitionGoodie::factory()->create(['milestone_order_number' => 1, 'is_active' => true]);
        AcquisitionGoodie::factory()->inactive()->create(['milestone_order_number' => 1]); // inactive — must never be picked
        AcquisitionGoodie::factory()->create(['milestone_order_number' => 2]); // wrong slot — must never be picked for order 1

        $product = Product::factory()->create();

        // Run across several fresh users so a non-deterministic ->random()
        // pick among a single active candidate is still exercised more than
        // once — here there's only one eligible candidate, so this also
        // doubles as "always picks the one eligible goodie."
        foreach (range(1, 5) as $i) {
            $user = User::factory()->create();
            $order = $this->placeOrder($user, $product);

            $this->assertDatabaseHas('user_milestone_rewards', [
                'order_id' => $order->id,
                'acquisition_goodie_id' => $activeSlot1->id,
            ]);
        }
    }

    public function test_selection_is_random_among_multiple_active_goodies_for_the_same_slot(): void
    {
        $candidates = AcquisitionGoodie::factory()->count(2)->create(['milestone_order_number' => 1]);
        $product = Product::factory()->create();

        $pickedIds = collect();
        foreach (range(1, 12) as $i) {
            $user = User::factory()->create();
            $order = $this->placeOrder($user, $product);
            $reward = UserMilestoneReward::where('order_id', $order->id)->firstOrFail();
            $pickedIds->push($reward->acquisition_goodie_id);
        }

        // Every pick must be one of the two configured candidates...
        $this->assertEmpty($pickedIds->diff($candidates->pluck('id')));
        // ...and (overwhelmingly likely across 12 draws) both were picked at least once.
        $this->assertCount(2, $pickedIds->unique());
    }

    public function test_zero_active_goodies_for_a_slot_still_records_the_milestone_instead_of_blocking_the_order(): void
    {
        AcquisitionGoodie::factory()->inactive()->create(['milestone_order_number' => 1]);
        $user = User::factory()->create();
        $product = Product::factory()->create();

        $order = $this->placeOrder($user, $product);

        $this->assertDatabaseHas('user_milestone_rewards', [
            'order_id' => $order->id,
            'milestone_order_number' => 1,
            'acquisition_goodie_id' => null,
        ]);
    }
}
