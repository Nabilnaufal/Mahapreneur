<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use App\Support\AuthToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, string $email): User
    {
        return User::create([
            'name' => 'Uji '.$role,
            'email' => $email,
            'password' => 'Rahasia123',
            'role' => $role,
            'email_verified_at' => now(),
        ]);
    }

    private function completedOrder(Store $store, int $total, int $fee): Order
    {
        $customer = $this->user('CUSTOMER', 'customer-'.uniqid().'@example.test');

        return Order::create([
            'order_number' => 'MP-'.uniqid(),
            'customer_id' => $customer->id,
            'store_id' => $store->id,
            'status' => 'COMPLETED',
            'payment_status' => 'PAID',
            'payment_method' => 'COD',
            'subtotal' => $total,
            'total' => $total,
            'platform_fee' => $fee,
            'recipient_name' => 'Alya',
            'recipient_phone' => '081234567890',
            'address' => 'Kos Melati',
            'completed_at' => now(),
        ]);
    }

    public function test_commission_is_split_between_admin_and_seller(): void
    {
        $admin = $this->user('SUPERADMIN', 'admin@example.test');
        $seller = $this->user('SELLER', 'seller@example.test');
        $store = Store::create([
            'user_id' => $seller->id,
            'name' => 'Toko Uji',
            'slug' => 'toko-uji',
            'status' => 'ACTIVE',
        ]);

        $this->completedOrder($store, 100_000, 10_000);
        $this->completedOrder($store, 50_000, 5_000);

        $this->withToken(AuthToken::issue($admin))
            ->getJson('/api/admin/finance')
            ->assertOk()
            ->assertJsonPath('data.balance', 15_000)
            ->assertJsonPath('data.available', 15_000);

        $this->withToken(AuthToken::issue($seller))
            ->getJson('/api/seller/finance')
            ->assertOk()
            ->assertJsonPath('data.balance', 135_000);
    }

    public function test_admin_can_change_the_platform_fee_percent(): void
    {
        $admin = $this->user('SUPERADMIN', 'admin@example.test');

        $this->withToken(AuthToken::issue($admin))
            ->patchJson('/api/admin/finance/settings', ['fee_percent' => 2.5])
            ->assertOk()
            ->assertJsonPath('data.feePercent', 2.5);

        // Hanya admin yang bisa mengubah persentase.
        $seller = $this->user('SELLER', 'seller@example.test');
        $this->withToken(AuthToken::issue($seller))
            ->patchJson('/api/admin/finance/settings', ['fee_percent' => 40])
            ->assertForbidden();
    }

    public function test_seller_withdraws_up_to_the_available_balance(): void
    {
        $seller = $this->user('SELLER', 'seller@example.test');
        $store = Store::create([
            'user_id' => $seller->id,
            'name' => 'Toko Uji',
            'slug' => 'toko-uji',
            'status' => 'ACTIVE',
        ]);
        $this->completedOrder($store, 100_000, 10_000);

        $token = AuthToken::issue($seller);

        // Rekening tujuan wajib diisi sebelum menarik dana.
        $this->withToken($token)
            ->postJson('/api/seller/finance/withdrawals', ['amount' => 50_000])
            ->assertStatus(400);

        $this->withToken($token)
            ->patchJson('/api/seller/finance/account', [
                'bank_name' => 'BCA',
                'bank_account_number' => '1234567890',
                'bank_account_holder' => 'Uji Seller',
            ])
            ->assertOk()
            ->assertJsonPath('data.account.bankName', 'BCA');

        $this->withToken($token)
            ->postJson('/api/seller/finance/withdrawals', ['amount' => 50_000])
            ->assertOk()
            ->assertJsonPath('data.available', 40_000);

        $this->assertDatabaseHas('withdrawals', [
            'user_id' => $seller->id,
            'amount' => 50_000,
            'bank_name' => 'BCA',
        ]);

        $this->withToken($token)
            ->postJson('/api/seller/finance/withdrawals', ['amount' => 90_000])
            ->assertStatus(400);

        $this->withToken($token)
            ->getJson('/api/seller/finance')
            ->assertOk()
            ->assertJsonPath('data.balance', 90_000)
            ->assertJsonPath('data.withdrawn', 50_000)
            ->assertJsonPath('data.available', 40_000);
    }

    public function test_seller_dashboard_shows_gross_and_net_revenue(): void
    {
        $seller = $this->user('SELLER', 'seller@example.test');
        $store = Store::create([
            'user_id' => $seller->id,
            'name' => 'Toko Uji',
            'slug' => 'toko-uji',
            'status' => 'ACTIVE',
        ]);
        $this->completedOrder($store, 100_000, 10_000);

        // Pesanan lunas yang belum selesai: masuk pendapatan kotor, belum ada komisi.
        $customer = $this->user('CUSTOMER', 'customer-2@example.test');
        Order::create([
            'order_number' => 'MP-456',
            'customer_id' => $customer->id,
            'store_id' => $store->id,
            'status' => 'PROCESSING',
            'payment_status' => 'PAID',
            'payment_method' => 'COD',
            'subtotal' => 50_000,
            'total' => 50_000,
            'recipient_name' => 'Alya',
            'recipient_phone' => '081234567890',
            'address' => 'Kos Melati',
        ]);

        $this->withToken(AuthToken::issue($seller))
            ->getJson('/api/seller/dashboard')
            ->assertOk()
            ->assertJsonPath('data.stats.revenue', 150_000)
            ->assertJsonPath('data.stats.netRevenue', 140_000);
    }

    public function test_completing_an_order_freezes_the_platform_fee(): void
    {
        $admin = $this->user('SUPERADMIN', 'admin@example.test');
        $seller = $this->user('SELLER', 'seller@example.test');
        $customer = $this->user('CUSTOMER', 'customer@example.test');
        $store = Store::create([
            'user_id' => $seller->id,
            'name' => 'Toko Uji',
            'slug' => 'toko-uji',
            'status' => 'ACTIVE',
        ]);
        $order = Order::create([
            'order_number' => 'MP-123',
            'customer_id' => $customer->id,
            'store_id' => $store->id,
            'status' => 'ON_DELIVERY',
            'payment_status' => 'PAID',
            'payment_method' => 'COD',
            'subtotal' => 200_000,
            'total' => 200_000,
            'recipient_name' => 'Alya',
            'recipient_phone' => '081234567890',
            'address' => 'Kos Melati',
        ]);

        $this->withToken(AuthToken::issue($admin))
            ->patchJson('/api/admin/finance/settings', ['fee_percent' => 10])
            ->assertOk();

        $this->withToken(AuthToken::issue($seller))
            ->patchJson("/api/seller/orders/{$order->id}/status", ['status' => 'COMPLETED'])
            ->assertOk();

        // 10% dari 200.000 dibekukan pada pesanan.
        $this->assertSame(20_000, $order->fresh()->platform_fee);

        // Perubahan persentase setelahnya tidak mengubah pesanan lama.
        $this->withToken(AuthToken::issue($admin))
            ->patchJson('/api/admin/finance/settings', ['fee_percent' => 30])
            ->assertOk();

        $this->assertSame(20_000, $order->fresh()->platform_fee);
        $this->withToken(AuthToken::issue($admin))
            ->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.stats.totalCommission', 20_000);
    }
}
