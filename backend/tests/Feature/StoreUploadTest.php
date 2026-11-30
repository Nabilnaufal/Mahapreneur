<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use App\Support\AuthToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class StoreUploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_seller_can_replace_the_store_banner(): void
    {
        $seller = User::create([
            'name' => 'Seller Uji',
            'email' => 'seller-uji@example.test',
            'password' => 'Rahasia123',
            'role' => 'SELLER',
            'email_verified_at' => now(),
        ]);
        $store = Store::create([
            'user_id' => $seller->id,
            'name' => 'Toko Uji',
            'slug' => 'toko-uji',
            'status' => 'ACTIVE',
        ]);

        // PNG 1x1 asli: aturan `image` butuh file gambar sungguhan (GD tidak tersedia di CI).
        $path = tempnam(sys_get_temp_dir(), 'banner').'.png';
        file_put_contents($path, base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='
        ));
        $file = new UploadedFile($path, 'banner.png', 'image/png', null, true);

        $response = $this->withToken(AuthToken::issue($seller))
            ->post('/api/seller/store/banner', ['image' => $file], ['Accept' => 'application/json']);

        @unlink($path);
        $response->assertOk()->assertJsonPath('data.store.banner', fn (string $url) => str_contains($url, '/uploads/stores/'));

        $banner = $store->fresh()->banner;
        $this->assertNotEmpty($banner);
        @unlink(public_path($banner));
    }
}
