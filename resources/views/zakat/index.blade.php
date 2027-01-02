@extends('layouts.dashboard')

@section('content')
    <div class="space-y-6">
        <div class="flex flex-col gap-4 border-b border-gray-800 pb-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <div class="flex items-center gap-2">
                    <h2 class="text-xl font-bold text-white">Zakat Calculator</h2>
                    <span class="rounded-full border border-emerald-500/30 bg-emerald-500/10 px-2.5 py-0.5 text-[10px] font-semibold uppercase tracking-wider text-emerald-300">2.5% Annual</span>
                </div>
                <p class="mt-0.5 text-xs text-gray-400">Cash in hand and inventory are pre-filled from the database and remain editable. All calculations run in your browser.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" id="zakat-copy-btn" class="inline-flex items-center rounded-lg border border-gray-700 bg-gray-900 px-3 py-2 text-xs font-semibold text-gray-200 transition-colors hover:bg-gray-800 hover:text-white">
                    <i class="fas fa-copy mr-1.5"></i>Copy Summary
                </button>
                <button type="button" id="zakat-print-btn" class="inline-flex items-center rounded-lg border border-gray-700 bg-gray-900 px-3 py-2 text-xs font-semibold text-gray-200 transition-colors hover:bg-gray-800 hover:text-white">
                    <i class="fas fa-print mr-1.5"></i>Print
                </button>
                <button type="button" id="zakat-reset-btn" class="inline-flex items-center rounded-lg border border-red-900/60 bg-red-950/30 px-3 py-2 text-xs font-semibold text-red-300 transition-colors hover:bg-red-900/40 hover:text-red-200">
                    <i class="fas fa-rotate-left mr-1.5"></i>Reset
                </button>
            </div>
        </div>

        <div id="zakat-copy-toast" role="status" class="hidden rounded-lg border border-emerald-800 bg-emerald-950/40 px-4 py-2.5 text-xs text-emerald-300">
            Summary copied to clipboard.
        </div>

        <div class="grid grid-cols-1 gap-6 xl:grid-cols-12">
            <div class="space-y-6 xl:col-span-8">
                <!-- Nisab & Metal Rates -->
                <section class="rounded-xl border border-gray-800 bg-gray-900 p-5 space-y-4">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h3 class="text-sm font-bold text-white">Nisab Threshold &amp; Metal Rates</h3>
                            <p class="text-xs text-gray-400">Choose your Nisab basis and enter today's local market rates (PKR).</p>
                        </div>
                        <div class="inline-flex rounded-lg border border-gray-700 bg-gray-950 p-1 text-xs">
                            <button type="button" data-weight-unit="tola" class="rounded-md bg-amber-500 px-3 py-1 font-semibold text-gray-950 transition-colors">Tola</button>
                            <button type="button" data-weight-unit="gram" class="rounded-md px-3 py-1 font-semibold text-gray-400 transition-colors hover:text-white">Gram</button>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <label class="flex cursor-pointer items-start gap-3 rounded-lg border border-amber-500/50 bg-amber-500/5 p-3 transition-colors" data-nisab-card="silver">
                            <input type="radio" name="nisab_standard" value="silver" checked class="mt-0.5 border-gray-600 bg-gray-950 text-amber-500 focus:ring-amber-500">
                            <div>
                                <div class="text-xs font-bold text-white">Silver Nisab (Recommended)</div>
                                <div class="text-[11px] text-gray-400">52.5 tolas / 612.36 grams</div>
                            </div>
                        </label>
                        <label class="flex cursor-pointer items-start gap-3 rounded-lg border border-gray-800 bg-gray-950/60 p-3 transition-colors" data-nisab-card="gold">
                            <input type="radio" name="nisab_standard" value="gold" class="mt-0.5 border-gray-600 bg-gray-950 text-amber-500 focus:ring-amber-500">
                            <div>
                                <div class="text-xs font-bold text-white">Gold Nisab</div>
                                <div class="text-[11px] text-gray-400">7.5 tolas / 87.48 grams</div>
                            </div>
                        </label>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="gold_rate" class="mb-1 block text-xs font-medium text-gray-300">
                                Gold Rate (Rs per <span data-unit-label>tola</span>)
                            </label>
                            <input id="gold_rate" type="number" min="0" step="any" placeholder="e.g. 280000" data-zakat-input
                                class="w-full rounded-lg border border-gray-700 bg-gray-950 px-3 py-2 text-sm text-gray-100 placeholder-gray-600 focus:border-amber-500 focus:outline-none">
                        </div>
                        <div>
                            <label for="silver_rate" class="mb-1 block text-xs font-medium text-gray-300">
                                Silver Rate (Rs per <span data-unit-label>tola</span>)
                            </label>
                            <input id="silver_rate" type="number" min="0" step="any" placeholder="e.g. 3200" data-zakat-input
                                class="w-full rounded-lg border border-gray-700 bg-gray-950 px-3 py-2 text-sm text-gray-100 placeholder-gray-600 focus:border-amber-500 focus:outline-none">
                        </div>
                    </div>
                </section>

                <!-- Zakatable Assets -->
                <section class="rounded-xl border border-gray-800 bg-gray-900 p-5 space-y-4">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-sm font-bold text-white">Zakatable Assets</h3>
                            <p class="text-xs text-gray-400">Assets held for one lunar year (Hawl) at their current market value.</p>
                        </div>
                        <span class="rounded bg-gray-800 px-2 py-1 font-mono text-xs text-emerald-300" id="zakat-assets-badge">Rs 0.00</span>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <div class="mb-1 flex items-center justify-between gap-2">
                                <label for="cash_in_hand" class="block text-xs font-medium text-gray-300">Cash in Hand &amp; Bank Accounts (Rs)</label>
                                @if ($dbCashInHand !== null)
                                    <button type="button" data-reset-to-db="cash_in_hand" class="text-[11px] font-medium text-amber-400 hover:text-amber-300">
                                        Use DB (Rs {{ number_format($dbCashInHand, 2) }})
                                    </button>
                                @endif
                            </div>
                            <input id="cash_in_hand" type="number" min="0" step="any" placeholder="0"
                                value="{{ $dbCashInHand !== null ? number_format($dbCashInHand, 2, '.', '') : '' }}"
                                @if ($dbCashInHand !== null) data-db-value="{{ number_format($dbCashInHand, 2, '.', '') }}" @endif
                                data-asset-amount data-zakat-input
                                class="w-full rounded-lg border border-gray-700 bg-gray-950 px-3 py-2 text-sm text-gray-100 placeholder-gray-600 focus:border-amber-500 focus:outline-none">
                            @if ($dbCashInHand !== null)
                                <p class="mt-1 text-[11px] text-gray-500" data-db-status="cash_in_hand">Fetched from DB (editable).</p>
                            @endif
                        </div>

                        <div>
                            <div class="mb-1 flex items-center justify-between gap-2">
                                <label for="business_inventory" class="block text-xs font-medium text-gray-300">Business Inventory / Stock Value (Rs)</label>
                                @if ($dbInventoryValue !== null)
                                    <button type="button" data-reset-to-db="business_inventory" class="text-[11px] font-medium text-amber-400 hover:text-amber-300">
                                        Use DB (Rs {{ number_format($dbInventoryValue, 2) }})
                                    </button>
                                @endif
                            </div>
                            <input id="business_inventory" type="number" min="0" step="any" placeholder="0"
                                value="{{ $dbInventoryValue !== null ? number_format($dbInventoryValue, 2, '.', '') : '' }}"
                                @if ($dbInventoryValue !== null) data-db-value="{{ number_format($dbInventoryValue, 2, '.', '') }}" @endif
                                data-asset-amount data-zakat-input
                                class="w-full rounded-lg border border-gray-700 bg-gray-950 px-3 py-2 text-sm text-gray-100 placeholder-gray-600 focus:border-amber-500 focus:outline-none">
                            @if ($dbInventoryValue !== null)
                                <p class="mt-1 text-[11px] text-gray-500" data-db-status="business_inventory">Fetched from DB (editable).</p>
                            @endif
                        </div>

                        <div>
                            <label for="investments" class="mb-1 block text-xs font-medium text-gray-300">Investments, Shares &amp; Mutual Funds (Rs)</label>
                            <input id="investments" type="number" min="0" step="any" placeholder="0" data-asset-amount data-zakat-input
                                class="w-full rounded-lg border border-gray-700 bg-gray-950 px-3 py-2 text-sm text-gray-100 placeholder-gray-600 focus:border-amber-500 focus:outline-none">
                        </div>

                        <div>
                            <label for="receivables" class="mb-1 block text-xs font-medium text-gray-300">Receivables / Money Owed to You (Rs)</label>
                            <input id="receivables" type="number" min="0" step="any" placeholder="0" data-asset-amount data-zakat-input
                                class="w-full rounded-lg border border-gray-700 bg-gray-950 px-3 py-2 text-sm text-gray-100 placeholder-gray-600 focus:border-amber-500 focus:outline-none">
                        </div>

                        <div class="rounded-lg border border-gray-800 bg-gray-950/60 p-3 space-y-2">
                            <div class="text-xs font-semibold text-amber-300">Gold Holdings</div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label for="gold_weight" class="mb-1 block text-[11px] text-gray-400">Weight (<span data-unit-label>tola</span>)</label>
                                    <input id="gold_weight" type="number" min="0" step="any" placeholder="0" data-zakat-input
                                        class="w-full rounded-lg border border-gray-700 bg-gray-900 px-2.5 py-1.5 text-xs text-gray-100 placeholder-gray-600 focus:border-amber-500 focus:outline-none">
                                </div>
                                <div>
                                    <label for="gold_value" class="mb-1 block text-[11px] text-gray-400">OR Direct Value (Rs)</label>
                                    <input id="gold_value" type="number" min="0" step="any" placeholder="0" data-zakat-input
                                        class="w-full rounded-lg border border-gray-700 bg-gray-900 px-2.5 py-1.5 text-xs text-gray-100 placeholder-gray-600 focus:border-amber-500 focus:outline-none">
                                </div>
                            </div>
                            <div class="text-[11px] text-gray-500">Computed Gold Value: <span id="gold_computed_value" class="font-mono text-gray-300">Rs 0.00</span></div>
                        </div>

                        <div class="rounded-lg border border-gray-800 bg-gray-950/60 p-3 space-y-2">
                            <div class="text-xs font-semibold text-gray-200">Silver Holdings</div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label for="silver_weight" class="mb-1 block text-[11px] text-gray-400">Weight (<span data-unit-label>tola</span>)</label>
                                    <input id="silver_weight" type="number" min="0" step="any" placeholder="0" data-zakat-input
                                        class="w-full rounded-lg border border-gray-700 bg-gray-900 px-2.5 py-1.5 text-xs text-gray-100 placeholder-gray-600 focus:border-amber-500 focus:outline-none">
                                </div>
                                <div>
                                    <label for="silver_value" class="mb-1 block text-[11px] text-gray-400">OR Direct Value (Rs)</label>
                                    <input id="silver_value" type="number" min="0" step="any" placeholder="0" data-zakat-input
                                        class="w-full rounded-lg border border-gray-700 bg-gray-900 px-2.5 py-1.5 text-xs text-gray-100 placeholder-gray-600 focus:border-amber-500 focus:outline-none">
                                </div>
                            </div>
                            <div class="text-[11px] text-gray-500">Computed Silver Value: <span id="silver_computed_value" class="font-mono text-gray-300">Rs 0.00</span></div>
                        </div>

                        <div class="sm:col-span-2">
                            <label for="other_assets" class="mb-1 block text-xs font-medium text-gray-300">Other Zakatable Assets (Foreign Currency, Prize Bonds, etc.) (Rs)</label>
                            <input id="other_assets" type="number" min="0" step="any" placeholder="0" data-asset-amount data-zakat-input
                                class="w-full rounded-lg border border-gray-700 bg-gray-950 px-3 py-2 text-sm text-gray-100 placeholder-gray-600 focus:border-amber-500 focus:outline-none">
                        </div>
                    </div>
                </section>

                <!-- Deductible Liabilities -->
                <section class="rounded-xl border border-gray-800 bg-gray-900 p-5 space-y-4">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-sm font-bold text-white">Deductible Liabilities</h3>
                            <p class="text-xs text-gray-400">Current debts and immediate obligations subtracted before calculating Zakat.</p>
                        </div>
                        <span class="rounded bg-gray-800 px-2 py-1 font-mono text-xs text-red-300" id="zakat-liabilities-badge">Rs 0.00</span>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <div>
                            <label for="short_term_debts" class="mb-1 block text-xs font-medium text-gray-300">Short-Term Loans / Debts (Rs)</label>
                            <input id="short_term_debts" type="number" min="0" step="any" placeholder="0" data-liability-amount data-zakat-input
                                class="w-full rounded-lg border border-gray-700 bg-gray-950 px-3 py-2 text-sm text-gray-100 placeholder-gray-600 focus:border-amber-500 focus:outline-none">
                        </div>
                        <div>
                            <label for="immediate_bills" class="mb-1 block text-xs font-medium text-gray-300">Bills &amp; Salaries Due (Rs)</label>
                            <input id="immediate_bills" type="number" min="0" step="any" placeholder="0" data-liability-amount data-zakat-input
                                class="w-full rounded-lg border border-gray-700 bg-gray-950 px-3 py-2 text-sm text-gray-100 placeholder-gray-600 focus:border-amber-500 focus:outline-none">
                        </div>
                        <div>
                            <label for="other_liabilities" class="mb-1 block text-xs font-medium text-gray-300">Other Liabilities (Rs)</label>
                            <input id="other_liabilities" type="number" min="0" step="any" placeholder="0" data-liability-amount data-zakat-input
                                class="w-full rounded-lg border border-gray-700 bg-gray-950 px-3 py-2 text-sm text-gray-100 placeholder-gray-600 focus:border-amber-500 focus:outline-none">
                        </div>
                    </div>
                </section>
            </div>

            <!-- Live Summary Card -->
            <div class="xl:col-span-4">
                <aside class="rounded-xl border border-gray-800 bg-gray-900 p-5 space-y-5 xl:sticky xl:top-24">
                    <div class="flex items-center justify-between border-b border-gray-800 pb-3">
                        <h3 class="text-sm font-bold text-white">Zakat Summary</h3>
                        <span id="zakat-status-badge" class="rounded-full border border-gray-700 bg-gray-800 px-2.5 py-0.5 text-[10px] font-semibold uppercase tracking-wider text-gray-300">
                            Enter Rates
                        </span>
                    </div>

                    <div class="rounded-xl border border-amber-500/30 bg-amber-500/10 p-4 text-center">
                        <div class="text-[11px] font-semibold uppercase tracking-wider text-amber-300">Total Zakat Due (2.5%)</div>
                        <div id="zakat-due-amount" class="mt-1 font-mono text-3xl font-bold text-white">Rs 0.00</div>
                        <div id="zakat-due-note" class="mt-1 text-[11px] text-amber-200/80">Enter market rate to check Nisab eligibility.</div>
                    </div>

                    <div class="space-y-2.5 text-xs">
                        <div class="flex items-center justify-between">
                            <span class="text-gray-400">Total Zakatable Assets</span>
                            <span id="summary-assets" class="font-mono font-semibold text-emerald-300">Rs 0.00</span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-gray-400">Total Liabilities</span>
                            <span id="summary-liabilities" class="font-mono font-semibold text-red-300">- Rs 0.00</span>
                        </div>
                        <div class="border-t border-gray-800 pt-2.5 flex items-center justify-between">
                            <span class="font-semibold text-white">Net Zakatable Wealth</span>
                            <span id="summary-net" class="font-mono font-bold text-white">Rs 0.00</span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-gray-400">Nisab Threshold (<span id="summary-nisab-type">Silver</span>)</span>
                            <span id="summary-nisab" class="font-mono font-semibold text-gray-200">Rs 0.00</span>
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between text-[11px] text-gray-400">
                            <span>Net Wealth vs Nisab</span>
                            <span id="nisab-progress-label" class="font-mono">0%</span>
                        </div>
                        <div class="h-2 w-full overflow-hidden rounded-full bg-gray-800">
                            <div id="nisab-progress-bar" class="h-full rounded-full bg-amber-500 transition-all duration-200" style="width: 0%"></div>
                        </div>
                    </div>

                    <div class="rounded-lg border border-gray-800 bg-gray-950/60 p-3 text-[11px] leading-relaxed text-gray-400">
                        <i class="fas fa-info-circle mr-1 text-amber-500"></i>
                        This calculator uses 2.5% of net zakatable wealth held for one lunar year (Hawl). For complex business partnerships or agricultural/mineral assets, please confirm with a qualified scholar.
                    </div>
                </aside>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
    (() => {
        const NISAB_WEIGHTS = {
            gold: { tola: 7.5, gram: 87.48 },
            silver: { tola: 52.5, gram: 612.36 },
        };
        const STORAGE_KEY = 'voltcraft_zakat_calculator_v1';

        let weightUnit = 'tola';

        const formatMoney = (value) => {
            const safe = Number.isFinite(value) ? value : 0;
            return 'Rs ' + safe.toLocaleString('en-PK', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2,
            });
        };

        const readNumber = (id) => {
            const el = document.getElementById(id);
            if (!el) return 0;
            const parsed = parseFloat(el.value);
            return Number.isFinite(parsed) && parsed > 0 ? parsed : 0;
        };

        const getNisabStandard = () => {
            const checked = document.querySelector('input[name="nisab_standard"]:checked');
            return checked && checked.value === 'gold' ? 'gold' : 'silver';
        };

        const updateWeightUnitUI = () => {
            document.querySelectorAll('[data-unit-label]').forEach((el) => {
                el.textContent = weightUnit;
            });
            document.querySelectorAll('[data-weight-unit]').forEach((btn) => {
                const isActive = btn.getAttribute('data-weight-unit') === weightUnit;
                btn.classList.toggle('bg-amber-500', isActive);
                btn.classList.toggle('text-gray-950', isActive);
                btn.classList.toggle('text-gray-400', !isActive);
                btn.classList.toggle('hover:text-white', !isActive);
            });
        };

        const updateNisabCardUI = (standard) => {
            document.querySelectorAll('[data-nisab-card]').forEach((card) => {
                const isActive = card.getAttribute('data-nisab-card') === standard;
                card.classList.toggle('border-amber-500/50', isActive);
                card.classList.toggle('bg-amber-500/5', isActive);
                card.classList.toggle('border-gray-800', !isActive);
                card.classList.toggle('bg-gray-950/60', !isActive);
            });
        };

        const computeValues = () => {
            const standard = getNisabStandard();
            const goldRate = readNumber('gold_rate');
            const silverRate = readNumber('silver_rate');

            const goldWeight = readNumber('gold_weight');
            const goldDirect = readNumber('gold_value');
            const goldComputed = goldDirect > 0 ? goldDirect : goldWeight * goldRate;

            const silverWeight = readNumber('silver_weight');
            const silverDirect = readNumber('silver_value');
            const silverComputed = silverDirect > 0 ? silverDirect : silverWeight * silverRate;

            let otherAssetSum = 0;
            document.querySelectorAll('[data-asset-amount]').forEach((el) => {
                const val = parseFloat(el.value);
                if (Number.isFinite(val) && val > 0) {
                    otherAssetSum += val;
                }
            });

            let liabilities = 0;
            document.querySelectorAll('[data-liability-amount]').forEach((el) => {
                const val = parseFloat(el.value);
                if (Number.isFinite(val) && val > 0) {
                    liabilities += val;
                }
            });

            const totalAssets = otherAssetSum + goldComputed + silverComputed;
            const netWealth = totalAssets - liabilities;
            const nisabRate = standard === 'gold' ? goldRate : silverRate;
            const nisabThreshold = nisabRate * NISAB_WEIGHTS[standard][weightUnit];

            const hasRate = nisabRate > 0;
            const isEligible = hasRate && netWealth >= nisabThreshold;
            const zakatDue = isEligible ? netWealth * 0.025 : 0;

            return {
                standard,
                goldComputed,
                silverComputed,
                totalAssets,
                liabilities,
                netWealth,
                nisabThreshold,
                hasRate,
                isEligible,
                zakatDue,
            };
        };

        const editedDbFields = new Set();

        const updateDbStatusUI = () => {
            document.querySelectorAll('[data-db-value]').forEach((el) => {
                const statusEl = document.querySelector(`[data-db-status="${el.id}"]`);
                if (!statusEl) return;
                const dbVal = el.getAttribute('data-db-value') ?? '';
                const isEdited = editedDbFields.has(el.id) && el.value !== dbVal;
                statusEl.textContent = isEdited
                    ? 'Edited manually — click "Use DB" above to revert.'
                    : 'Fetched from DB (editable).';
                statusEl.classList.toggle('text-amber-300', isEdited);
                statusEl.classList.toggle('text-gray-500', !isEdited);
            });
        };

        const saveState = () => {
            try {
                const payload = {
                    weightUnit,
                    nisabStandard: getNisabStandard(),
                    fields: {},
                    editedDbFields: Array.from(editedDbFields),
                };
                document.querySelectorAll('[data-zakat-input]').forEach((el) => {
                    if (!el.id) return;
                    if (el.hasAttribute('data-db-value') && !editedDbFields.has(el.id)) {
                        return;
                    }
                    payload.fields[el.id] = el.value;
                });
                localStorage.setItem(STORAGE_KEY, JSON.stringify(payload));
            } catch (_) {
                // Ignore storage quota or privacy-mode errors.
            }
        };

        const loadState = () => {
            try {
                const raw = localStorage.getItem(STORAGE_KEY);
                if (!raw) return;
                const payload = JSON.parse(raw);
                if (payload.weightUnit === 'gram' || payload.weightUnit === 'tola') {
                    weightUnit = payload.weightUnit;
                }
                if (payload.nisabStandard === 'gold' || payload.nisabStandard === 'silver') {
                    const radio = document.querySelector(`input[name="nisab_standard"][value="${payload.nisabStandard}"]`);
                    if (radio) radio.checked = true;
                }
                if (Array.isArray(payload.editedDbFields)) {
                    payload.editedDbFields.forEach((id) => {
                        if (typeof id === 'string') {
                            editedDbFields.add(id);
                        }
                    });
                }
                if (payload.fields && typeof payload.fields === 'object') {
                    Object.entries(payload.fields).forEach(([id, value]) => {
                        const el = document.getElementById(id);
                        if (!el || typeof value !== 'string') return;
                        if (el.hasAttribute('data-db-value') && !editedDbFields.has(id)) {
                            return;
                        }
                        el.value = value;
                    });
                }
            } catch (_) {
                // Ignore malformed stored state.
            }
        };

        const render = () => {
            const state = computeValues();
            updateWeightUnitUI();
            updateNisabCardUI(state.standard);
            updateDbStatusUI();

            document.getElementById('gold_computed_value').textContent = formatMoney(state.goldComputed);
            document.getElementById('silver_computed_value').textContent = formatMoney(state.silverComputed);
            document.getElementById('zakat-assets-badge').textContent = formatMoney(state.totalAssets);
            document.getElementById('zakat-liabilities-badge').textContent = formatMoney(state.liabilities);
            document.getElementById('summary-assets').textContent = formatMoney(state.totalAssets);
            document.getElementById('summary-liabilities').textContent = '- ' + formatMoney(state.liabilities);
            document.getElementById('summary-net').textContent = formatMoney(state.netWealth);
            document.getElementById('summary-nisab-type').textContent = state.standard === 'gold' ? 'Gold' : 'Silver';
            document.getElementById('summary-nisab').textContent = formatMoney(state.nisabThreshold);
            document.getElementById('zakat-due-amount').textContent = formatMoney(state.zakatDue);

            const statusBadge = document.getElementById('zakat-status-badge');
            const dueNote = document.getElementById('zakat-due-note');
            const progressBar = document.getElementById('nisab-progress-bar');
            const progressLabel = document.getElementById('nisab-progress-label');

            if (!state.hasRate) {
                statusBadge.textContent = 'Enter Rates';
                statusBadge.className = 'rounded-full border border-gray-700 bg-gray-800 px-2.5 py-0.5 text-[10px] font-semibold uppercase tracking-wider text-gray-300';
                dueNote.textContent = `Enter today's ${state.standard} rate per ${weightUnit} to check Nisab.`;
                progressBar.style.width = '0%';
                progressLabel.textContent = '0%';
            } else if (state.isEligible) {
                statusBadge.textContent = 'Zakat Payable';
                statusBadge.className = 'rounded-full border border-emerald-500/40 bg-emerald-500/15 px-2.5 py-0.5 text-[10px] font-semibold uppercase tracking-wider text-emerald-300';
                dueNote.textContent = 'Your net wealth meets or exceeds the Nisab threshold.';
                progressBar.style.width = '100%';
                const ratio = state.nisabThreshold > 0 ? Math.round((state.netWealth / state.nisabThreshold) * 100) : 100;
                progressLabel.textContent = `${ratio}%`;
            } else {
                statusBadge.textContent = 'Below Nisab';
                statusBadge.className = 'rounded-full border border-amber-500/30 bg-amber-500/10 px-2.5 py-0.5 text-[10px] font-semibold uppercase tracking-wider text-amber-300';
                const remaining = Math.max(0, state.nisabThreshold - state.netWealth);
                dueNote.textContent = `${formatMoney(remaining)} below the ${state.standard} Nisab threshold.`;
                const ratio = state.nisabThreshold > 0 ? Math.max(0, Math.min(100, Math.round((state.netWealth / state.nisabThreshold) * 100))) : 0;
                progressBar.style.width = `${ratio}%`;
                progressLabel.textContent = `${ratio}%`;
            }

            saveState();
        };

        document.querySelectorAll('[data-zakat-input]').forEach((el) => {
            el.addEventListener('input', () => {
                if (el.hasAttribute('data-db-value')) {
                    editedDbFields.add(el.id);
                }
                render();
            });
        });

        document.querySelectorAll('[data-reset-to-db]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const targetId = btn.getAttribute('data-reset-to-db');
                const el = targetId ? document.getElementById(targetId) : null;
                if (!el || !el.hasAttribute('data-db-value')) return;
                el.value = el.getAttribute('data-db-value') ?? '';
                editedDbFields.delete(el.id);
                render();
            });
        });

        document.querySelectorAll('input[name="nisab_standard"]').forEach((el) => {
            el.addEventListener('change', render);
        });

        document.querySelectorAll('[data-weight-unit]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const next = btn.getAttribute('data-weight-unit');
                if (next === 'tola' || next === 'gram') {
                    weightUnit = next;
                    render();
                }
            });
        });

        document.getElementById('zakat-reset-btn').addEventListener('click', () => {
            if (!window.confirm('Clear manual entries and reload database amounts?')) {
                return;
            }
            editedDbFields.clear();
            document.querySelectorAll('[data-zakat-input]').forEach((el) => {
                if (el.hasAttribute('data-db-value')) {
                    el.value = el.getAttribute('data-db-value') ?? '';
                } else {
                    el.value = '';
                }
            });
            try {
                localStorage.removeItem(STORAGE_KEY);
            } catch (_) {
                // Ignore storage errors.
            }
            render();
        });

        document.getElementById('zakat-print-btn').addEventListener('click', () => {
            window.print();
        });

        document.getElementById('zakat-copy-btn').addEventListener('click', async () => {
            const state = computeValues();
            const summary = [
                'Voltcraft ERP — Zakat Summary',
                `Nisab Basis: ${state.standard === 'gold' ? 'Gold' : 'Silver'} (${NISAB_WEIGHTS[state.standard][weightUnit]} ${weightUnit}s)`,
                `Nisab Threshold: ${formatMoney(state.nisabThreshold)}`,
                `Total Zakatable Assets: ${formatMoney(state.totalAssets)}`,
                `Total Liabilities: ${formatMoney(state.liabilities)}`,
                `Net Zakatable Wealth: ${formatMoney(state.netWealth)}`,
                `Status: ${!state.hasRate ? 'Rate not entered' : (state.isEligible ? 'Zakat Payable' : 'Below Nisab')}`,
                `Total Zakat Due (2.5%): ${formatMoney(state.zakatDue)}`,
            ].join('\n');

            const toast = document.getElementById('zakat-copy-toast');
            try {
                await navigator.clipboard.writeText(summary);
                toast.textContent = 'Summary copied to clipboard.';
                toast.classList.remove('hidden');
                setTimeout(() => toast.classList.add('hidden'), 2500);
            } catch (_) {
                toast.textContent = 'Could not copy automatically. Use Print instead.';
                toast.classList.remove('hidden');
                setTimeout(() => toast.classList.add('hidden'), 3000);
            }
        });

        loadState();
        render();
    })();
</script>
@endpush
