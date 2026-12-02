<p class="lc-help-text !mb-5">
    These bills are entered by total. Site links, keywords, and URLs stay on this page and are not included in the client billing report.
</p>
<div class="overflow-x-auto w-full max-w-full min-w-0">
    <table class="w-full min-w-[760px] border border-gray-200 border-collapse text-sm">
        <thead>
            <tr class="bg-[var(--sidebar-bg)] text-white">
                @foreach (['Campaign', 'Type', 'Quantity', 'Total', 'Status', 'Details'] as $heading)
                    <th class="border border-gray-200 font-sans !font-normal !px-3 !py-3 text-left">{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($outsideBills as $bill)
                <tr class="hover:bg-gray-50 border-b border-gray-100">
                    <td class="border border-gray-200 !px-3 !py-2.5 text-gray-900">{{ $bill->campaign_no }}</td>
                    <td class="border border-gray-200 !px-3 !py-2.5 text-gray-700">{{ $bill->kindLabel() }}</td>
                    <td class="border border-gray-200 !px-3 !py-2.5 text-gray-700 tabular-nums">{{ $bill->quantity }}</td>
                    <td class="border border-gray-200 !px-3 !py-2.5 font-semibold text-gray-900 tabular-nums">
                        {{ \App\Support\CurrencyFormatter::format($bill->billing_total, $bill->billing_currency) }}
                    </td>
                    <td class="border border-gray-200 !px-3 !py-2.5">
                        <span class="lc-status-badge {{ $bill->billing_payment_status === 'paid' ? 'paid' : 'unpaid' }}">
                            {{ \App\Services\LocalClientBillingService::paymentStatusLabel($bill->billing_payment_status) }}
                        </span>
                    </td>
                    <td class="border border-gray-200 !px-3 !py-2.5">
                        <div class="flex flex-wrap gap-2 items-center">
                            <button type="button" class="lc-table-btn lc-table-btn-view" data-lc-outside-details="{{ $bill->id }}">
                                <span class="material-symbols-outlined">visibility</span>
                                View
                            </button>
                            @include('admin.local-clients.partials.entered-bill-delete-form', ['localClient' => $localClient, 'bill' => $bill])
                        </div>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
