<template>
  <div class="space-y-6">
    <header>
      <h1 class="text-xl font-extrabold text-strong">{{ isAdmin ? 'Keuangan platform' : 'Keuangan toko' }}</h1>
      <p class="mt-1 text-sm text-muted">
        {{ isAdmin
          ? 'Komisi Mahapreneur dari pesanan yang sudah selesai, dan penarikan ke rekening tujuan.'
          : 'Saldo dari pesanan yang sudah selesai, siap ditarik ke rekening tujuan.' }}
      </p>
    </header>

    <div class="grid gap-5 lg:grid-cols-2">
      <section class="card p-5">
        <p class="text-xs font-bold uppercase tracking-wide text-muted">
          {{ isAdmin ? 'Total komisi terkumpul' : 'Total saldo' }}
        </p>
        <p class="mt-2 text-3xl font-extrabold text-strong">{{ formatRupiah(finance.balance) }}</p>
        <div class="mt-4 grid grid-cols-2 gap-3">
          <div class="rounded-xl bg-surface-muted px-3 py-2">
            <p class="text-[11px] font-semibold text-muted">Bisa ditarik</p>
            <p class="mt-0.5 text-sm font-extrabold text-strong">{{ formatRupiah(finance.available) }}</p>
          </div>
          <div class="rounded-xl bg-surface-muted px-3 py-2">
            <p class="text-[11px] font-semibold text-muted">Sudah ditarik</p>
            <p class="mt-0.5 text-sm font-extrabold text-strong">{{ formatRupiah(finance.withdrawn) }}</p>
          </div>
        </div>

        <form class="mt-5 space-y-3" @submit.prevent="withdraw">
          <label class="label" for="withdraw-amount">Nominal penarikan</label>
          <div class="flex flex-wrap gap-2">
            <input
              id="withdraw-amount"
              v-model.number="amount"
              type="number"
              inputmode="numeric"
              min="10000"
              step="1000"
              :max="finance.available"
              class="input min-w-0 flex-1"
              placeholder="10000"
            />
            <button type="button" class="btn btn-outline shrink-0" :disabled="!finance.available" @click="amount = finance.available">
              Tarik semua
            </button>
          </div>
          <p class="text-xs text-muted">Minimal {{ formatRupiah(10000) }}, maksimal {{ formatRupiah(finance.available) }}.</p>
          <button class="btn btn-primary w-full" :disabled="submitting || !finance.available">
            <Loader2 v-if="submitting" class="size-4 animate-spin" />
            Tarik dana
          </button>
        </form>
      </section>

      <section class="card p-5">
        <div class="flex items-start justify-between gap-3">
          <div>
            <h2 class="text-sm font-bold text-strong">Rekening tujuan penarikan</h2>
            <p class="mt-1 text-xs text-muted">Dana ditransfer ke rekening ini.</p>
          </div>
          <span class="grid size-9 place-items-center rounded-xl bg-surface-muted text-primary dark:text-tertiary">
            <Landmark class="size-4.5" />
          </span>
        </div>

        <form class="mt-4 space-y-3" @submit.prevent="saveAccount">
          <div>
            <label class="label" for="bank-name">Bank</label>
            <input id="bank-name" v-model="account.bankName" list="bank-options" class="input" placeholder="BCA" maxlength="60" required />
            <datalist id="bank-options">
              <option v-for="bank in banks" :key="bank" :value="bank" />
            </datalist>
          </div>
          <div>
            <label class="label" for="bank-number">Nomor rekening</label>
            <input id="bank-number" v-model="account.bankAccountNumber" class="input" inputmode="numeric" placeholder="1234567890" maxlength="40" required />
          </div>
          <div>
            <label class="label" for="bank-holder">Nama pemilik rekening</label>
            <input id="bank-holder" v-model="account.bankAccountHolder" class="input" placeholder="Sesuai buku tabungan" maxlength="80" required />
          </div>
          <button class="btn btn-outline w-full" :disabled="savingAccount">
            <Loader2 v-if="savingAccount" class="size-4 animate-spin" />
            Simpan rekening
          </button>
        </form>
      </section>
    </div>

    <section v-if="isAdmin" class="card p-5">
      <h2 class="text-sm font-bold text-strong">Biaya platform (komisi Mahapreneur)</h2>
      <p class="mt-1 text-xs text-muted">
        Dipotong dari setiap pesanan yang selesai. Sisanya masuk ke saldo penjual,
        sedangkan potongannya masuk ke saldo admin. Berlaku untuk pesanan berikutnya.
      </p>
      <form class="mt-4 flex flex-wrap items-end gap-2" @submit.prevent="saveFee">
        <div>
          <label class="label" for="fee-percent">Persentase</label>
          <div class="flex items-center gap-2">
            <input id="fee-percent" v-model.number="feePercent" type="number" min="0" max="50" step="0.5" class="input w-28" required />
            <span class="text-sm font-bold text-muted">%</span>
          </div>
        </div>
        <button class="btn btn-primary" :disabled="savingFee">
          <Loader2 v-if="savingFee" class="size-4 animate-spin" />
          Simpan
        </button>
      </form>
    </section>

    <section class="card overflow-hidden">
      <header class="border-b border-line px-5 py-4">
        <h2 class="text-sm font-bold text-strong">Riwayat penarikan</h2>
      </header>
      <div v-if="withdrawals.length" class="divide-y divide-[color:var(--line)]">
        <div v-for="item in withdrawals" :key="item.id" class="flex flex-wrap items-center gap-3 px-5 py-3.5">
          <div class="min-w-0 flex-1">
            <p class="text-sm font-bold text-strong">{{ formatRupiah(item.amount) }}</p>
            <p class="text-[11px] text-muted">{{ item.bankName }} · {{ item.bankAccountNumber }} · {{ item.bankAccountHolder }}</p>
          </div>
          <span class="text-xs text-muted">{{ formatDate(item.createdAt) }}</span>
        </div>
      </div>
      <p v-else class="px-5 py-10 text-center text-sm text-muted">Belum ada penarikan dana.</p>
    </section>
  </div>
</template>

<script setup lang="ts">
import { Landmark, Loader2 } from 'lucide-vue-next';

const props = defineProps<{
  mode: 'seller' | 'admin';
}>();

interface Withdrawal {
  id: number;
  amount: number;
  bankName: string;
  bankAccountNumber: string;
  bankAccountHolder: string;
  createdAt: string;
}

interface FinanceData {
  feePercent: number;
  balance: number;
  withdrawn: number;
  available: number;
  account: { bankName: string | null; bankAccountNumber: string | null; bankAccountHolder: string | null };
  withdrawals: Withdrawal[];
}

const banks = ['BCA', 'BRI', 'BNI', 'Mandiri', 'BSI', 'BTN', 'CIMB Niaga', 'Permata', 'BJB', 'DANA', 'OVO', 'ShopeePay'];

const api = useApi();
const ui = useUiStore();
const isAdmin = computed(() => props.mode === 'admin');
const endpoint = computed(() => (isAdmin.value ? '/admin/finance' : '/seller/finance'));

const { data, refresh } = await useAsyncData(
  `finance-${props.mode}`,
  () => api.get<FinanceData>(endpoint.value),
);

const finance = computed<FinanceData>(() => data.value ?? {
  feePercent: 0,
  balance: 0,
  withdrawn: 0,
  available: 0,
  account: { bankName: null, bankAccountNumber: null, bankAccountHolder: null },
  withdrawals: [],
});
const withdrawals = computed(() => finance.value.withdrawals);

const amount = ref<number | null>(null);
const feePercent = ref(finance.value.feePercent);
const account = reactive({
  bankName: finance.value.account.bankName ?? '',
  bankAccountNumber: finance.value.account.bankAccountNumber ?? '',
  bankAccountHolder: finance.value.account.bankAccountHolder ?? '',
});

watch(data, (value) => {
  feePercent.value = value?.feePercent ?? 0;
  account.bankName = value?.account.bankName ?? '';
  account.bankAccountNumber = value?.account.bankAccountNumber ?? '';
  account.bankAccountHolder = value?.account.bankAccountHolder ?? '';
});

const submitting = ref(false);
const savingAccount = ref(false);
const savingFee = ref(false);

async function withdraw() {
  submitting.value = true;
  try {
    await api.post(`${endpoint.value}/withdrawals`, { amount: amount.value });
    ui.toast('Penarikan dana dicatat. Dana ditransfer ke rekening tujuan.', 'success');
    amount.value = null;
    await refresh();
  } catch (error) {
    ui.toast(apiError(error, 'Gagal menarik dana'), 'error');
  } finally {
    submitting.value = false;
  }
}

async function saveAccount() {
  savingAccount.value = true;
  try {
    await api.patch(`${endpoint.value}/account`, account);
    ui.toast('Rekening tujuan disimpan.', 'success');
    await refresh();
  } catch (error) {
    ui.toast(apiError(error, 'Gagal menyimpan rekening'), 'error');
  } finally {
    savingAccount.value = false;
  }
}

async function saveFee() {
  savingFee.value = true;
  try {
    await api.patch('/admin/finance/settings', { fee_percent: feePercent.value });
    ui.toast('Biaya platform diperbarui.', 'success');
    await refresh();
  } catch (error) {
    ui.toast(apiError(error, 'Gagal menyimpan biaya platform'), 'error');
  } finally {
    savingFee.value = false;
  }
}

function formatDate(value: string) {
  return new Date(value).toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
}
</script>
