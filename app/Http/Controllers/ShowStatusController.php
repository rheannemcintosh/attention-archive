<?php

namespace App\Http\Controllers;

use App\Enums\MediaStatus;
use App\Http\Controllers\Concerns\FindsArchivedShows;
use App\Http\Requests\Shows\MarkShowStatusRequest;
use App\Http\Requests\Shows\MarkWatchedRequest;
use App\Models\MediaItem;
use App\Models\MediaLog;
use App\Support\RoughDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Marks a show as started, finished or dropped, or clears its status. The
 * episodes watched are never changed. The day a show was dropped is kept as
 * its log's finish date, as both are the day the user stopped watching.
 */
class ShowStatusController extends Controller
{
    use FindsArchivedShows;

    /**
     * Mark the show as started, finished or dropped, or change when it was.
     */
    public function update(MarkShowStatusRequest $request, MediaItem $show): RedirectResponse
    {
        $log = $this->showLog($request, $show);
        $when = $request->roughDate();

        if ($request->status() === MediaStatus::Started) {
            $log->update(['status' => MediaStatus::Started, 'started' => $when, 'finished' => null]);

            return back();
        }

        $this->ensureInOrder($log->started, $when, $request->status() === MediaStatus::Dropped
            ? __('You can\'t have dropped it before you started it.')
            : __('You can\'t have finished it before you started it.'));

        $log->update(['status' => $request->status(), 'finished' => $when]);

        return back();
    }

    /**
     * Change when the show was started, leaving its status as it is.
     */
    public function updateStarted(MarkWatchedRequest $request, MediaItem $show): RedirectResponse
    {
        $log = $this->showLog($request, $show);
        $when = $request->roughDate();

        abort_if($log->status === MediaStatus::Planned, 404);

        $this->ensureInOrder($when, $log->finished, __('You can\'t have started it after you stopped watching it.'));

        $log->update(['started' => $when]);

        return back();
    }

    /**
     * Clear the show's status and its dates, keeping it in the archive.
     */
    public function destroy(Request $request, MediaItem $show): RedirectResponse
    {
        $this->showLog($request, $show)->update([
            'status' => MediaStatus::Planned,
            'started' => null,
            'finished' => null,
        ]);

        return back();
    }

    private function showLog(Request $request, MediaItem $show): MediaLog
    {
        $this->ensureInArchive($request, $show);

        return MediaLog::query()->whereBelongsTo($request->user())->whereBelongsTo($show)->firstOrFail();
    }

    /**
     * @throws ValidationException
     */
    private function ensureInOrder(?RoughDate $started, ?RoughDate $finished, string $message): void
    {
        if ($started !== null && $finished !== null && $finished->isBefore($started)) {
            throw ValidationException::withMessages(['date' => $message]);
        }
    }
}
