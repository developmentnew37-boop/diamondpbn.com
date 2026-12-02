@php
    $outsideDetails = $outsideBills->mapWithKeys(function ($bill) {
        return [
            (string) $bill->id => [
                'campaign_no' => $bill->campaign_no,
                'sites' => (string) ($bill->post_links ?? ''),
                'keywords' => (string) ($bill->keyword ?? ''),
                'links' => (string) ($bill->target_url ?? ''),
            ],
        ];
    });
@endphp

<div id="lc-outside-details-modal" class="lc-modal" hidden aria-hidden="true">
    <div class="lc-modal-backdrop" data-lc-outside-details-close tabindex="-1"></div>
    <div class="lc-modal-dialog lc-modal-dialog-form" role="dialog" aria-modal="true" aria-labelledby="lc-outside-details-title">
        <div class="lc-modal-header">
            <h3 id="lc-outside-details-title">Outside links</h3>
            <button type="button" class="lc-modal-close" data-lc-outside-details-close aria-label="Close">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <div class="lc-modal-body">
            <div>
                <label for="lc-outside-details-sites" class="lc-modal-label">Sites</label>
                <p id="lc-outside-details-sites-count" class="lc-manual-count">0 sites</p>
                <textarea id="lc-outside-details-sites" class="lc-modal-input" rows="6" readonly></textarea>
            </div>
            <div class="!mt-3">
                <label for="lc-outside-details-keywords" class="lc-modal-label">Keywords</label>
                <p id="lc-outside-details-keywords-count" class="lc-manual-count">0 keywords</p>
                <textarea id="lc-outside-details-keywords" class="lc-modal-input" rows="6" readonly></textarea>
            </div>
            <div class="!mt-3">
                <label for="lc-outside-details-links" class="lc-modal-label">Links</label>
                <p id="lc-outside-details-links-count" class="lc-manual-count">0 links</p>
                <textarea id="lc-outside-details-links" class="lc-modal-input" rows="6" readonly></textarea>
            </div>
        </div>
        <div class="lc-modal-footer">
            <button type="button" class="lc-btn-secondary !min-h-[40px]" data-lc-outside-details-close>Close</button>
        </div>
    </div>
</div>

<script type="application/json" id="lc-outside-details-data">@json($outsideDetails)</script>
<script>
    (function () {
        const modal = document.getElementById('lc-outside-details-modal');
        const dataNode = document.getElementById('lc-outside-details-data');
        if (!modal || !dataNode) {
            return;
        }

        const records = JSON.parse(dataNode.textContent || '{}');
        const title = document.getElementById('lc-outside-details-title');
        const fields = {
            sites: document.getElementById('lc-outside-details-sites'),
            keywords: document.getElementById('lc-outside-details-keywords'),
            links: document.getElementById('lc-outside-details-links'),
        };
        const counts = {
            sites: document.getElementById('lc-outside-details-sites-count'),
            keywords: document.getElementById('lc-outside-details-keywords-count'),
            links: document.getElementById('lc-outside-details-links-count'),
        };
        const nouns = {
            sites: ['site', 'sites'],
            keywords: ['keyword', 'keywords'],
            links: ['link', 'links'],
        };

        function lineCount(value) {
            return String(value || '').split(/\r\n|\r|\n/).map(function (line) {
                return line.trim();
            }).filter(function (line) {
                return line !== '';
            }).length;
        }

        function closeModal() {
            modal.hidden = true;
            modal.setAttribute('aria-hidden', 'true');
            if (!document.querySelector('.lc-modal:not([hidden])')) {
                document.body.style.overflow = '';
            }
        }

        function openModal(id) {
            const record = records[id] || records[String(id)];
            if (!record) {
                return;
            }
            if (title) {
                title.textContent = record.campaign_no || 'Outside links';
            }
            Object.keys(fields).forEach(function (key) {
                const value = record[key] || '';
                if (fields[key]) {
                    fields[key].value = value;
                }
                if (counts[key]) {
                    const count = lineCount(value);
                    const noun = count === 1 ? nouns[key][0] : nouns[key][1];
                    counts[key].textContent = count + ' ' + noun;
                }
            });
            modal.hidden = false;
            modal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';
            fields.sites?.focus();
        }

        document.querySelectorAll('[data-lc-outside-details]').forEach(function (button) {
            button.addEventListener('click', function () {
                openModal(button.getAttribute('data-lc-outside-details'));
            });
        });
        modal.querySelectorAll('[data-lc-outside-details-close]').forEach(function (button) {
            button.addEventListener('click', closeModal);
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !modal.hidden) {
                closeModal();
            }
        });
    })();
</script>
