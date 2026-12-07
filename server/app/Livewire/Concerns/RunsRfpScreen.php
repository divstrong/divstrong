<?php

namespace App\Livewire\Concerns;

use App\Actions\ScreenRfp;
use App\Filament\Resources\RfpScreenResource;
use App\Models\RfpScreen;

/**
 * The Screen and Rescan modals don't analyze inside their own Livewire request: an analysis can
 * take minutes, and the proxy in front of the site gives up on a request long before that, which
 * showed "There was an error while attempting to load this page" even though the work finished.
 *
 * Instead the modal starts the screen ("analyzing"), its view fires the rfp-screens.run route
 * without waiting for it, and wire:poll calls checkStatus() until the screen completes or fails.
 *
 * The using component declares $screenId, $runUrl, $state, $score, $scoreLabel, $modelLabel,
 * $viewUrl and $errorMessage.
 */
trait RunsRfpScreen
{
    protected function beginRun(ScreenRfp $screenAction, RfpScreen $screen, bool $notify): void
    {
        $screenAction->queue($screen, $notify);

        $this->screenId = $screen->id;
        $this->runUrl = route('rfp-screens.run', $screen);
        $this->state = 'analyzing';
    }

    public function checkStatus(): void
    {
        if ($this->state !== 'analyzing' || ! $this->screenId) {
            return;
        }

        $screen = RfpScreen::find($this->screenId);

        if (! $screen) {
            $this->showFailure('This screen no longer exists.');

            return;
        }

        if ($screen->status === 'completed') {
            $this->score = $screen->score;
            $this->scoreLabel = $screen->score_label;
            $this->modelLabel = $screen->scanned_with_model_label;
            $this->viewUrl = RfpScreenResource::getUrl('view', ['record' => $screen]);
            $this->state = 'complete';
        } elseif ($screen->status === 'failed') {
            $this->showFailure($screen->raw_response ?: 'The analysis failed.');
        } elseif ($screen->updated_at->lt(now()->subMinutes(ScreenRfp::STALE_AFTER_MINUTES))) {
            $message = 'The analysis did not finish within ' . ScreenRfp::STALE_AFTER_MINUTES . ' minutes. Please try again.';
            $screen->update(['status' => 'failed', 'raw_response' => $message]);
            $this->showFailure($message);
        }
    }

    /** The run request was refused outright (signed out, no permission, expired page), so nothing is running. */
    public function markRunFailed(int $httpStatus): void
    {
        if ($this->state !== 'analyzing' || ! $this->screenId) {
            return;
        }

        $message = $httpStatus === 419
            ? 'Your session expired before the analysis could start. Please reload the page and try again.'
            : "The analysis could not be started (HTTP {$httpStatus}).";

        RfpScreen::whereKey($this->screenId)->where('status', 'analyzing')
            ->update(['status' => 'failed', 'raw_response' => $message]);

        $this->showFailure($message);
    }

    private function showFailure(string $message): void
    {
        $this->errorMessage = $message;
        $this->state = 'failed';
    }
}
