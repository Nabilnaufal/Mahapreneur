<?php

namespace App\Support;

use App\Models\Order;
use App\Models\Setting;
use App\Models\Withdrawal;

/**
 * Perhitungan saldo seller dan admin.
 *
 * Uang dianggap masuk ke saldo hanya setelah pesanan berstatus COMPLETED
 * (dana sudah diterima seller). Komisi platform dibekukan di
 * `orders.platform_fee` saat status itu tercapai.
 */
class Finance
{
    private const FEE_KEY = 'platform_fee_percent';

    public static function feePercent(): float
    {
        $value = Setting::get(self::FEE_KEY, (string) config('mahapreneur.platform_fee_percent', 5));

        return round((float) $value, 2);
    }

    public static function setFeePercent(float $percent): void
    {
        Setting::put(self::FEE_KEY, (string) round($percent, 2));
    }

    /** Komisi platform untuk satu pesanan, dibulatkan ke rupiah. */
    public static function feeFor(int $total): int
    {
        return (int) round($total * self::feePercent() / 100);
    }

    public static function sellerBalance(int $storeId): int
    {
        return (int) Order::query()
            ->where('store_id', $storeId)
            ->where('status', 'COMPLETED')
            ->selectRaw('COALESCE(SUM(total - platform_fee), 0) AS balance')
            ->value('balance');
    }

    public static function platformBalance(): int
    {
        return (int) Order::query()
            ->where('status', 'COMPLETED')
            ->sum('platform_fee');
    }

    public static function withdrawn(int $userId): int
    {
        return (int) Withdrawal::query()->where('user_id', $userId)->sum('amount');
    }
}
