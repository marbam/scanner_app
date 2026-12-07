<?php

use App\Http\Controllers\PushoverTestController;
use App\Livewire\Amoeba\Board as AmoebaBoard;
use App\Livewire\Books\History as BooksHistory;
use App\Livewire\Dashboard\Index as DashboardIndex;
use App\Livewire\Day\Backdate as DayBackdate;
use App\Livewire\Day\Index as DayIndex;
use App\Livewire\Diary\Add as DiaryAdd;
use App\Livewire\Diary\History as DiaryHistory;
use App\Livewire\Facebook\Memories\Index as FacebookMemoriesIndex;
use App\Livewire\Facebook\Posts\Index as FacebookPostsIndex;
use App\Livewire\Games\Index as GamesIndex;
use App\Livewire\Games\Played as GamesPlayed;
use App\Livewire\Habits\Activities as HabitsActivities;
use App\Livewire\Habits\Log as HabitsLog;
use App\Livewire\Habits\Summary as HabitsSummary;
use App\Livewire\Habits\Tracker as HabitsTracker;
use App\Livewire\Highlights\Add as HighlightsAdd;
use App\Livewire\Highlights\History as HighlightsHistory;
use App\Livewire\Interests\Index as InterestsIndex;
use App\Livewire\PlanningApplications\Index as PlanningApplicationsIndex;
use App\Livewire\Reminders\Index as RemindersIndex;
use App\Livewire\Reminders\Yearly as RemindersYearly;
use App\Livewire\Review\Index as ReviewIndex;
use App\Livewire\Review\Month as ReviewMonth;
use App\Livewire\Squares\Board as SquaresBoard;
use App\Livewire\Twitter\Memories\Index as TwitterMemoriesIndex;
use App\Livewire\Watching\Backdate as WatchingBackdate;
use App\Livewire\Watching\History as WatchingHistory;
use App\Livewire\Watching\Today as WatchingToday;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check() ? redirect()->route('dashboard') : redirect()->route('login'))->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('dashboard', DashboardIndex::class)->name('dashboard');

    Route::livewire('day', DayIndex::class)->name('day');

    Route::livewire('day/backdate', DayBackdate::class)->name('day.backdate');

    Route::livewire('books/history', BooksHistory::class)->name('books.history');

    Route::livewire('highlights', HighlightsHistory::class)->name('highlights.history');

    Route::livewire('highlights/add', HighlightsAdd::class)->name('highlights.add');

    Route::livewire('diary', DiaryHistory::class)->name('diary.history');

    Route::livewire('diary/add', DiaryAdd::class)->name('diary.add');

    Route::livewire('review', ReviewIndex::class)->name('review');

    Route::livewire('review/month', ReviewMonth::class)->name('review.month');

    Route::livewire('scans', InterestsIndex::class)->name('scans.index');

    Route::livewire('bristol-adverts', PlanningApplicationsIndex::class)->name('planning-applications.index');

    Route::livewire('facebook/posts', FacebookPostsIndex::class)->name('facebook.posts.index');

    Route::livewire('facebook/memories', FacebookMemoriesIndex::class)->name('facebook.memories.index');

    Route::livewire('twitter/memories', TwitterMemoriesIndex::class)->name('twitter.memories.index');

    Route::livewire('habits/log', HabitsLog::class)->name('habits.log');

    Route::livewire('habits/tracker', HabitsTracker::class)->name('habits.tracker');

    Route::livewire('habits/summary', HabitsSummary::class)->name('habits.summary');

    Route::livewire('habits/activities', HabitsActivities::class)->name('habits.activities');

    Route::livewire('watching/today', WatchingToday::class)->name('watching.today');

    Route::livewire('watching/backdate', WatchingBackdate::class)->name('watching.backdate');

    Route::livewire('watching/history', WatchingHistory::class)->name('watching.history');

    Route::livewire('reminders', RemindersIndex::class)->name('reminders.index');

    Route::livewire('reminders/yearly', RemindersYearly::class)->name('reminders.yearly');

    Route::livewire('games', GamesIndex::class)->name('games.index');

    Route::livewire('games/played', GamesPlayed::class)->name('games.played');

    Route::livewire('squares', SquaresBoard::class)->name('squares');

    Route::livewire('amoeba', AmoebaBoard::class)->name('amoeba');

    Route::get('pushover-test', PushoverTestController::class)
        ->middleware('throttle:6,1')
        ->name('pushover.test');
});

require __DIR__.'/settings.php';
