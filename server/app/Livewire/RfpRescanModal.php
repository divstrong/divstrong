<?php

namespace App\Livewire;

use App\Actions\ScreenRfp;
use App\Livewire\Concerns\RunsRfpScreen;
use App\Models\RfpScreen;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class RfpRescanModal extends Component
{
    use RunsRfpScreen;
    use WithFileUploads;

    #[Locked]
    public int $screenId;

    #[Locked]
    public ?string $runUrl = null;

    /** form → analyzing → complete | failed */
    public string $state = 'form';

    public $replacementFile = null;

    public ?int $score = null;
    public ?string $scoreLabel = null;
    public ?string $modelLabel = null;
    public ?string $viewUrl = null;
    public ?string $errorMessage = null;

    protected function rules(): array
    {
        return [
            'replacementFile' => 'nullable|file|max:20480|mimes:pdf,doc,docx,txt,csv,md',
        ];
    }

    /** Swap the file if given and start the analysis; see RunsRfpScreen for why it doesn't run here. */
    public function rescan(ScreenRfp $screenAction): void
    {
        $this->validate();

        $screen = RfpScreen::findOrFail($this->screenId);

        if ($screen->status === 'analyzing' && $screen->updated_at->gt(now()->subMinutes(ScreenRfp::STALE_AFTER_MINUTES))) {
            $this->errorMessage = 'This RFP is already being analyzed. Give it a few minutes, then reload the page.';
            $this->state = 'failed';

            return;
        }

        try {
            $screenAction->startRescan($screen, $this->replacementFile);
            $this->beginRun($screenAction, $screen, notify: false);
        } catch (\Throwable $e) {
            Log::error('RFP rescan failed', [
                'rfp_screen_id' => $this->screenId,
                'error' => $e->getMessage(),
            ]);
            $this->errorMessage = $e->getMessage();
            $this->state = 'failed';
        }
    }

    public function reset_(): void
    {
        $this->reset(['state', 'replacementFile', 'runUrl', 'score', 'scoreLabel', 'modelLabel', 'viewUrl', 'errorMessage']);
        $this->state = 'form';
    }

    public function render()
    {
        return view('livewire.rfp-rescan-modal');
    }
}
