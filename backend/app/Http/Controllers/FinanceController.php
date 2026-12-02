<?php

namespace App\Http\Controllers;

use App\Exceptions\ApiException;
use App\Models\User;
use App\Models\Withdrawal;
use App\Support\Activity;
use App\Support\Finance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Keuangan seller dan admin.
 *
 * Satu controller untuk dua role: sumber saldonya saja yang berbeda
 * (seller = pesanan selesai di tokonya, admin = komisi platform).
 */
class FinanceController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $balance = $this->balance($user);
        $withdrawn = Finance::withdrawn($user->id);

        return $this->ok([
            'feePercent' => Finance::feePercent(),
            'balance' => $balance,
            'withdrawn' => $withdrawn,
            'available' => max($balance - $withdrawn, 0),
            'account' => $this->account($user),
            'withdrawals' => Withdrawal::query()
                ->where('user_id', $user->id)
                ->latest('id')
                ->take(20)
                ->get(),
        ]);
    }

    public function updateAccount(Request $request)
    {
        $data = $request->validate([
            'bank_name' => ['required', 'string', 'max:60'],
            'bank_account_number' => ['required', 'string', 'max:40'],
            'bank_account_holder' => ['required', 'string', 'max:80'],
        ], [
            'bank_name.required' => 'Pilih atau isi nama bank.',
            'bank_account_number.required' => 'Isi nomor rekening.',
            'bank_account_holder.required' => 'Isi nama pemilik rekening.',
        ]);

        $request->user()->update($data);

        return $this->ok(
            ['account' => $this->account($request->user()->fresh())],
            'Rekening penarikan disimpan',
        );
    }

    public function withdraw(Request $request)
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:10000'],
        ], [
            'amount.required' => 'Isi nominal penarikan.',
            'amount.integer' => 'Nominal penarikan harus angka bulat.',
            'amount.min' => 'Penarikan minimal Rp 10.000.',
        ]);

        $user = $request->user();

        if (blank($user->bank_name) || blank($user->bank_account_number) || blank($user->bank_account_holder)) {
            throw ApiException::badRequest('Lengkapi rekening tujuan penarikan terlebih dahulu');
        }

        $withdrawal = DB::transaction(function () use ($user, $data) {
            $available = $this->available($user);

            if ($data['amount'] > $available) {
                throw ApiException::badRequest('Saldo yang bisa ditarik hanya Rp '.number_format($available, 0, ',', '.'));
            }

            return Withdrawal::create([
                'user_id' => $user->id,
                'amount' => $data['amount'],
                'bank_name' => $user->bank_name,
                'bank_account_number' => $user->bank_account_number,
                'bank_account_holder' => $user->bank_account_holder,
            ]);
        });

        Activity::log(
            $user->id,
            'WITHDRAWAL_CREATED',
            'Withdrawal',
            $withdrawal->id,
            'Menarik saldo Rp '.number_format($withdrawal->amount, 0, ',', '.'),
        );

        return $this->ok([
            'withdrawal' => $withdrawal,
            'available' => $this->available($user),
        ], 'Penarikan dana dicatat dan akan ditransfer ke rekening tujuan');
    }

    public function updateSettings(Request $request)
    {
        $data = $request->validate([
            'fee_percent' => ['required', 'numeric', 'min:0', 'max:50'],
        ], [
            'fee_percent.required' => 'Isi persentase biaya platform.',
            'fee_percent.numeric' => 'Persentase harus berupa angka.',
            'fee_percent.max' => 'Persentase maksimal 50%.',
        ]);

        Finance::setFeePercent((float) $data['fee_percent']);

        Activity::log(
            $request->user()->id,
            'PLATFORM_FEE_UPDATED',
            'Setting',
            'platform_fee_percent',
            'Biaya platform diubah menjadi '.Finance::feePercent().'%',
        );

        return $this->ok([
            'feePercent' => Finance::feePercent(),
            'balance' => $this->balance($request->user()->fresh()),
        ], 'Biaya platform diperbarui. Berlaku untuk pesanan yang selesai berikutnya.');
    }

    private function balance(User $user): int
    {
        if ($user->role === 'SUPERADMIN') {
            return Finance::platformBalance();
        }

        return $user->store ? Finance::sellerBalance($user->store->id) : 0;
    }

    private function available(User $user): int
    {
        return max($this->balance($user) - Finance::withdrawn($user->id), 0);
    }

    /** @return array{bankName: ?string, bankAccountNumber: ?string, bankAccountHolder: ?string} */
    private function account(User $user): array
    {
        return [
            'bankName' => $user->bank_name,
            'bankAccountNumber' => $user->bank_account_number,
            'bankAccountHolder' => $user->bank_account_holder,
        ];
    }
}
