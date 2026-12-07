{{--
    The "analyzing" state of the Screen/Rescan modals (see App\Livewire\Concerns\RunsRfpScreen).
    Fires the run request once without waiting on it, and polls the screen's status meanwhile.
    A proxy timeout on the run request (502/504) is expected for long analyses and is ignored:
    the server keeps working. Only an outright refusal means nothing is running.
--}}
<div
    wire:key="rfp-run-{{ $screenId }}"
    wire:poll.3s="checkStatus"
    x-data
    x-init="
        fetch(@js($runUrl), {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-CSRF-TOKEN': @js(csrf_token()), 'Accept': 'application/json' },
        }).then((r) => {
            if ([401, 403, 404, 419].includes(r.status)) $wire.markRunFailed(r.status)
        }).catch(() => {})
    "
    style="display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 2rem 1rem;"
>
    @include('livewire.partials.rfp-analyzing-loader')
</div>
