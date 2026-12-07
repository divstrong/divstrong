<?php

namespace App\Livewire;

use App\Actions\ScreenRfp;
use App\Filament\Resources\RfpScreenResource;
use App\Livewire\Concerns\RunsRfpScreen;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class RfpScreenCreateModal extends Component
{
    use RunsRfpScreen;
    use WithFileUploads;

    /** form → analyzing → complete | failed */
    public string $state = 'form';

    #[Locked]
    public ?int $screenId = null;

    #[Locked]
    public ?string $runUrl = null;

    public $file = null;
    public string $prompt = '';

    public ?int $score = null;
    public ?string $scoreLabel = null;
    public ?string $modelLabel = null;
    public ?string $viewUrl = null;
    public ?string $errorMessage = null;

    public function mount(): void
    {
        $this->prompt = RfpScreenResource::getDefaultPrompt();
    }

    protected function rules(): array
    {
        return [
            'file' => 'required|file|max:20480|mimes:pdf,doc,docx,txt,csv,md',
            'prompt' => 'required|string',
        ];
    }

    protected function messages(): array
    {
        return [
            'file.required' => 'Please upload an RFP document to screen.',
        ];
    }

    /** Save the upload and start the analysis; see RunsRfpScreen for why it doesn't run here. */
    public function screen(ScreenRfp $screenAction): void
    {
        $this->validate();

        try {
            $screen = $screenAction->start(Auth::user(), $this->file, $this->prompt);

            // The run emails the result when it finishes.
            $this->beginRun($screenAction, $screen, notify: true);
        } catch (\Throwable $e) {
            Log::error('RFP create+screen failed', [
                'error' => $e->getMessage(),
            ]);
            $this->errorMessage = $e->getMessage();
            $this->state = 'failed';
        }
    }

    public function reset_(): void
    {
        $this->reset(['state', 'file', 'screenId', 'runUrl', 'score', 'scoreLabel', 'modelLabel', 'viewUrl', 'errorMessage']);
        $this->prompt = RfpScreenResource::getDefaultPrompt();
        $this->state = 'form';
    }

    public function render()
    {
        return view('livewire.rfp-screen-create-modal');
    }
}
