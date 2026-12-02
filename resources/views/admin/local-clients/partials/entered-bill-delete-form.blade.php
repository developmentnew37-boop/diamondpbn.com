<form method="POST"
    action="{{ route('admin.local-clients.manual-billings.destroy', [$localClient, $bill]) }}"
    class="inline"
    onsubmit="return confirm({{ json_encode('Delete '.$bill->campaign_no.'? It will leave the client billing report. This cannot be undone.') }});">
    @csrf
    @method('DELETE')
    <button type="submit" class="lc-table-btn lc-table-btn-delete">
        <span class="material-symbols-outlined">delete</span>
        Delete
    </button>
</form>
