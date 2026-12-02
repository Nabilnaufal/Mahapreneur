<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Rekening tujuan penarikan saldo (seller & admin).
            $table->string('bank_name', 60)->nullable();
            $table->string('bank_account_number', 40)->nullable();
            $table->string('bank_account_holder', 80)->nullable();
        });

        // Komisi dibekukan saat pesanan selesai, jadi perubahan persentase
        // oleh admin tidak mengubah riwayat pesanan lama.
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedInteger('platform_fee')->default(0);
        });

        Schema::create('withdrawals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('amount');
            $table->string('bank_name', 60);
            $table->string('bank_account_number', 40);
            $table->string('bank_account_holder', 80);
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->string('value', 255);
        });

        $percent = (float) config('mahapreneur.platform_fee_percent', 5);

        DB::table('settings')->insert([
            'key' => 'platform_fee_percent',
            'value' => (string) $percent,
        ]);

        DB::table('orders')->where('status', 'COMPLETED')
            ->update(['platform_fee' => DB::raw("CAST(ROUND(total * {$percent} / 100) AS UNSIGNED)")]);
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('withdrawals');

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('platform_fee');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['bank_name', 'bank_account_number', 'bank_account_holder']);
        });
    }
};
