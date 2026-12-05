<?php

use App\Enums\DatePrecision;
use App\Enums\MediaStatus;
use App\Enums\Reaction;
use App\Models\MediaItem;
use App\Models\MediaLog;
use App\Models\User;
use App\Support\RoughDate;
use Illuminate\Support\Facades\DB;

test('a history entry can be saved against a show, a season or an episode', function (string $level) {
    $show = MediaItem::factory()->create();
    $season = MediaItem::factory()->season($show)->create();
    $episode = MediaItem::factory()->episode($season)->create();
    $item = compact('show', 'season', 'episode')[$level];
    $user = User::factory()->create();

    $user->mediaLogs()->create([
        'media_item_id' => $item->id,
        'status' => MediaStatus::Finished,
        'started' => RoughDate::day(2025, 2, 14),
        'finished' => RoughDate::month(2025, 3),
        'reaction' => Reaction::Praiseworthy,
    ]);

    $log = MediaLog::sole();

    expect($log->mediaItem->is($item))->toBeTrue()
        ->and($log->user->is($user))->toBeTrue()
        ->and($log->status)->toBe(MediaStatus::Finished)
        ->and($log->started?->equals(RoughDate::day(2025, 2, 14)))->toBeTrue()
        ->and($log->finished?->equals(RoughDate::month(2025, 3)))->toBeTrue()
        ->and($log->reaction)->toBe(Reaction::Praiseworthy);
})->with(['show', 'season', 'episode']);

test('a rough date reads back the way it was saved', function (RoughDate $date, ?string $storedDate) {
    $log = MediaLog::factory()->create(['status' => MediaStatus::Started, 'started' => $date]);

    $stored = DB::table('media_logs')->where('id', $log->id)->first();
    $readBack = MediaLog::find($log->id)->started;

    expect($stored->started_on === null ? null : substr($stored->started_on, 0, 10))->toBe($storedDate)
        ->and($stored->started_on_precision)->toBe($date->precision->value)
        ->and($readBack?->equals($date))->toBeTrue()
        ->and($readBack?->precision)->toBe($date->precision);
})->with([
    'day' => [RoughDate::day(2019, 6, 21), '2019-06-21'],
    'month' => [RoughDate::month(2019, 6), '2019-06-01'],
    'year' => [RoughDate::year(2019), '2019-01-01'],
    'unknown' => [RoughDate::unknown(), null],
]);

test('a history entry with no dates reads back with no dates', function () {
    $log = MediaLog::factory()->create(['status' => MediaStatus::Planned]);

    $log = MediaLog::find($log->id);

    expect($log->started)->toBeNull()
        ->and($log->finished)->toBeNull()
        ->and($log->reaction)->toBeNull();
});

test('rough dates sort in order alongside exact ones', function () {
    $item = MediaItem::factory()->create();
    foreach ([RoughDate::day(2019, 6, 21), RoughDate::year(2018), RoughDate::month(2019, 6)] as $date) {
        MediaLog::factory()->create(['media_item_id' => $item->id, 'started' => $date]);
    }

    $precisions = MediaLog::orderBy('started_on')->get()->map(fn (MediaLog $log) => $log->started?->precision);

    expect($precisions->all())->toBe([DatePrecision::Year, DatePrecision::Month, DatePrecision::Day]);
});

test('deleting a user deletes their history but keeps the media', function () {
    $log = MediaLog::factory()->create();

    $log->user->delete();

    expect(MediaLog::count())->toBe(0)
        ->and(MediaItem::count())->toBe(1);
});
