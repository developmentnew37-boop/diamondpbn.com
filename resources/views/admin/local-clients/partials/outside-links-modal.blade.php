@php
    $outsideBillingTypes = [
        'post' => 'Post',
        'sidebar' => 'Sidebar',
        'hidden_links' => 'Hidden Links',
        'sticky' => 'Sticky',
        'schedule_post' => 'Schedule Post',
        'schedule_sidebar' => 'Schedule Blogroll',
        'schedule_sticky' => 'Schedule Sticky',
    ];
    $outsideOpenOnError = $errors->hasAny([
        'outside_campaign_no',
        'outside_campaign_type',
        'outside_payment_status',
        'outside_quantity',
        'outside_total',
        'outside_post_links',
        'outside_keyword',
        'outside_url',
    ]);
@endphp

<div id="lc-outside-billing-modal" class="lc-modal" hidden aria-hidden="true">
    <div class="lc-modal-backdrop" data-lc-outside-billing-close tabindex="-1"></div>
    <div class="lc-modal-dialog lc-modal-dialog-form" role="dialog" aria-modal="true" aria-labelledby="lc-outside-billing-title">
        <div class="lc-modal-header">
            <h3 id="lc-outside-billing-title">Outside links</h3>
            <button type="button" class="lc-modal-close" data-lc-outside-billing-close aria-label="Close">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <form method="POST" action="{{ route('admin.local-clients.outside-billings.store', $localClient) }}" id="lc-outside-billing-form">
            @csrf
            <div class="lc-modal-body">
                <p class="lc-help-text !mb-4">
                    Bill site links whose domains are not in the dashboard. Enter the total yourself. Quantity follows the site-link lines while that box has lines. If you also enter keywords, those two counts must match.
                </p>
                <div class="lc-manual-columns">
                    <div>
                        <div>
                            <label for="lc-outside-campaign-no" class="lc-modal-label">Campaign name</label>
                            <input type="text"
                                id="lc-outside-campaign-no"
                                name="outside_campaign_no"
                                value="{{ old('outside_campaign_no') }}"
                                maxlength="191"
                                required
                                class="lc-modal-input"
                                placeholder="Campaign name">
                            @error('outside_campaign_no')
                                <p class="lc-modal-error">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="!mt-3">
                            <label for="lc-outside-campaign-type" class="lc-modal-label">Campaign type</label>
                            <select id="lc-outside-campaign-type" name="outside_campaign_type" class="lc-modal-input" required>
                                @foreach ($outsideBillingTypes as $value => $label)
                                    <option value="{{ $value }}" @selected(old('outside_campaign_type', 'post') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('outside_campaign_type')
                                <p class="lc-modal-error">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="!mt-3">
                            <label for="lc-outside-payment-status" class="lc-modal-label">Payment status</label>
                            <select id="lc-outside-payment-status" name="outside_payment_status" class="lc-modal-input" required>
                                <option value="unpaid" @selected(old('outside_payment_status', 'unpaid') === 'unpaid')>Unpaid</option>
                                <option value="paid" @selected(old('outside_payment_status') === 'paid')>Paid</option>
                            </select>
                            @error('outside_payment_status')
                                <p class="lc-modal-error">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="!mt-3">
                            <label for="lc-outside-quantity" class="lc-modal-label">Quantity</label>
                            <input type="number"
                                id="lc-outside-quantity"
                                name="outside_quantity"
                                value="{{ old('outside_quantity', '1') }}"
                                min="1"
                                step="1"
                                required
                                class="lc-modal-input">
                            @error('outside_quantity')
                                <p class="lc-modal-error">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="!mt-3">
                            <label for="lc-outside-total" class="lc-modal-label">Total ({{ $localClient->default_currency }})</label>
                            <input type="number"
                                id="lc-outside-total"
                                name="outside_total"
                                value="{{ old('outside_total') }}"
                                min="0.01"
                                step="0.01"
                                required
                                class="lc-modal-input"
                                placeholder="0.00">
                            @error('outside_total')
                                <p class="lc-modal-error">{{ $message }}</p>
                            @enderror
                        </div>
                        <p id="lc-outside-match" class="lc-modal-error !mt-3" hidden></p>
                    </div>
                    <div>
                        <div>
                            <label for="lc-outside-post-links" class="lc-modal-label">Site links</label>
                            <p id="lc-outside-link-count" class="lc-manual-count">0 links</p>
                            <textarea id="lc-outside-post-links"
                                name="outside_post_links"
                                rows="6"
                                maxlength="50000"
                                class="lc-modal-input"
                                placeholder="One live URL per line">{{ old('outside_post_links') }}</textarea>
                            @error('outside_post_links')
                                <p class="lc-modal-error">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="!mt-3">
                            <label for="lc-outside-keyword" class="lc-modal-label">Keywords</label>
                            <p id="lc-outside-keyword-count" class="lc-manual-count">0 keywords</p>
                            <textarea id="lc-outside-keyword"
                                name="outside_keyword"
                                rows="6"
                                maxlength="50000"
                                class="lc-modal-input"
                                placeholder="Optional, one per line">{{ old('outside_keyword') }}</textarea>
                            @error('outside_keyword')
                                <p class="lc-modal-error">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="!mt-3">
                            <label for="lc-outside-url" class="lc-modal-label">URLs</label>
                            <p id="lc-outside-url-count" class="lc-manual-count">0 URLs</p>
                            <textarea id="lc-outside-url"
                                name="outside_url"
                                rows="6"
                                maxlength="50000"
                                class="lc-modal-input"
                                placeholder="Optional, one per line">{{ old('outside_url') }}</textarea>
                            @error('outside_url')
                                <p class="lc-modal-error">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </div>
            </div>
            <div class="lc-modal-footer">
                <button type="button" class="lc-btn-secondary !min-h-[40px]" data-lc-outside-billing-close>Cancel</button>
                <button type="submit" id="lc-outside-save" class="lc-theme-btn !min-h-[40px]">
                    <span class="material-symbols-outlined !text-base">receipt_long</span>
                    Save bill
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    (function () {
        const modal = document.getElementById('lc-outside-billing-modal');
        const form = document.getElementById('lc-outside-billing-form');
        if (!modal || !form) {
            return;
        }

        const linksInput = document.getElementById('lc-outside-post-links');
        const keywordInput = document.getElementById('lc-outside-keyword');
        const urlInput = document.getElementById('lc-outside-url');
        const quantityInput = document.getElementById('lc-outside-quantity');
        const linkCountNode = document.getElementById('lc-outside-link-count');
        const keywordCountNode = document.getElementById('lc-outside-keyword-count');
        const urlCountNode = document.getElementById('lc-outside-url-count');
        const matchNode = document.getElementById('lc-outside-match');
        const saveButton = document.getElementById('lc-outside-save');

        function lineCount(value) {
            return String(value || '').split(/\r\n|\r|\n/).map(function (line) {
                return line.trim();
            }).filter(function (line) {
                return line !== '';
            }).length;
        }

        function refresh(syncQuantity) {
            const links = lineCount(linksInput && linksInput.value);
            const keywords = lineCount(keywordInput && keywordInput.value);
            const urls = lineCount(urlInput && urlInput.value);
            if (linkCountNode) {
                linkCountNode.textContent = links + (links === 1 ? ' link' : ' links');
            }
            if (keywordCountNode) {
                keywordCountNode.textContent = keywords + (keywords === 1 ? ' keyword' : ' keywords');
            }
            if (urlCountNode) {
                urlCountNode.textContent = urls + (urls === 1 ? ' URL' : ' URLs');
            }
            if (syncQuantity && links > 0 && quantityInput) {
                quantityInput.value = String(links);
            }
            const mismatch = links > 0 && keywords > 0 && links !== keywords;
            if (matchNode) {
                matchNode.hidden = !mismatch;
                matchNode.textContent = mismatch
                    ? 'Keywords must match the ' + links + ' site links. Keywords are ' + keywords + '.'
                    : '';
            }
            if (saveButton) {
                saveButton.disabled = mismatch;
            }
        }

        function openModal() {
            modal.hidden = false;
            modal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';
            document.getElementById('lc-outside-campaign-no')?.focus();
        }

        function closeModal() {
            modal.hidden = true;
            modal.setAttribute('aria-hidden', 'true');
            document.body.style.overflow = '';
        }

        document.querySelectorAll('[data-lc-outside-billing-open]').forEach(function (button) {
            button.addEventListener('click', openModal);
        });
        modal.querySelectorAll('[data-lc-outside-billing-close]').forEach(function (button) {
            button.addEventListener('click', closeModal);
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !modal.hidden) {
                closeModal();
            }
        });
        linksInput?.addEventListener('input', function () {
            refresh(true);
        });
        keywordInput?.addEventListener('input', function () {
            refresh(false);
        });
        urlInput?.addEventListener('input', function () {
            refresh(false);
        });
        form.addEventListener('submit', function (event) {
            refresh(false);
            if (saveButton && saveButton.disabled) {
                event.preventDefault();
            }
        });
        refresh(false);

        @if ($outsideOpenOnError)
            openModal();
        @endif
    })();
</script>
