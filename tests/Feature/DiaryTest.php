<?php

use App\Livewire\Day\Backdate;
use App\Livewire\Day\Index as Day;
use App\Livewire\Diary\Add;
use App\Livewire\Diary\History;
use App\Models\DiaryEntry;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    $this->travelTo(now()->setDate(2026, 11, 7)->setTime(12, 0));
});

test('guests are redirected to the login page', function () {
    auth()->logout();

    $this->get(route('diary.add'))->assertRedirect(route('login'));
    $this->get(route('diary.history'))->assertRedirect(route('login'));
});

test('the books step moves on to what you did', function () {
    Livewire::test(Day::class)
        ->call('goTo', 'books')
        ->assertSee('No reading, on to what you did')
        ->call('goTo', 'diary')
        ->assertSee('What did you do today?');
});

test('notes are added under an area and shown in the summary, work first', function () {
    Livewire::test(Day::class)
        ->call('goTo', 'diary')
        ->set('newDiaryArea', DiaryEntry::FAMILY)
        ->set('newDiaryBody', ' Walk in Leigh Woods with the kids ')
        ->call('addDiaryEntry')
        ->assertSet('newDiaryBody', '')
        ->assertSet('newDiaryArea', DiaryEntry::FAMILY)
        ->set('newDiaryArea', DiaryEntry::WORK)
        ->set('newDiaryBody', 'Shipped the invoicing fix')
        ->call('addDiaryEntry')
        ->call('goTo', 'done')
        ->assertSeeInOrder(['What you did', 'Work', 'Shipped the invoicing fix', 'Family', 'Walk in Leigh Woods with the kids']);

    $entry = DiaryEntry::where('area', DiaryEntry::FAMILY)->sole();

    expect($entry->date->toDateString())->toBe('2026-11-07')
        ->and($entry->body)->toBe('Walk in Leigh Woods with the kids');
});

test('an empty note adds nothing, and an unknown area or over-long note is refused', function () {
    Livewire::test(Day::class)
        ->set('newDiaryBody', '  ')
        ->call('addDiaryEntry')
        ->set('newDiaryBody', 'Something')
        ->set('newDiaryArea', 'holiday')
        ->call('addDiaryEntry')
        ->assertHasErrors('newDiaryArea')
        ->set('newDiaryArea', DiaryEntry::WORK)
        ->set('newDiaryBody', str_repeat('a', DiaryEntry::MAX_LENGTH + 1))
        ->call('addDiaryEntry')
        ->assertHasErrors('newDiaryBody');

    expect(DiaryEntry::count())->toBe(0);
});

test('the next button saves a note left in the box', function () {
    Livewire::test(Day::class)
        ->call('goTo', 'diary')
        ->assertSee('Skip, on to highlights')
        ->set('newDiaryBody', 'Typed but not added')
        ->call('addDiaryEntry')
        ->call('goTo', 'highlight')
        ->call('goTo', 'diary')
        ->assertSee('On to highlights')
        ->assertDontSee('Skip, on to highlights');

    expect(DiaryEntry::sole()->body)->toBe('Typed but not added');
});

test('a note can be edited, moved to another area, and deleted by clearing it', function () {
    $entry = DiaryEntry::create(['date' => '2026-11-07', 'area' => DiaryEntry::WORK, 'body' => 'First go']);

    $component = Livewire::test(Day::class)
        ->call('editDiaryEntry', $entry->id)
        ->assertSet('editingDiaryBody', 'First go')
        ->set('editingDiaryBody', 'Picked the kids up early')
        ->set('editingDiaryArea', DiaryEntry::FAMILY)
        ->call('saveDiaryEntry')
        ->assertSet('editingDiaryId', null);

    expect($entry->fresh())->body->toBe('Picked the kids up early')->area->toBe(DiaryEntry::FAMILY);

    $component->call('editDiaryEntry', $entry->id)->set('editingDiaryBody', '')->call('saveDiaryEntry');

    expect(DiaryEntry::count())->toBe(0);
});

test('a note can be deleted, but only from its own day', function () {
    $today = DiaryEntry::create(['date' => '2026-11-07', 'area' => DiaryEntry::WORK, 'body' => 'Today']);
    $other = DiaryEntry::create(['date' => '2026-11-01', 'area' => DiaryEntry::WORK, 'body' => 'Another day']);

    Livewire::test(Day::class)
        ->call('deleteDiaryEntry', $other->id)
        ->call('deleteDiaryEntry', $today->id);

    expect(DiaryEntry::pluck('body')->all())->toBe(['Another day']);
});

test('backdating shows and adds notes for the chosen date', function () {
    DiaryEntry::create(['date' => '2026-11-06', 'area' => DiaryEntry::WORK, 'body' => 'Yesterday at work']);

    Livewire::withQueryParams(['step' => 'diary'])
        ->test(Backdate::class)
        ->assertSee('What did you do that day?')
        ->assertSee('Yesterday at work')
        ->call('previousDay')
        ->assertDontSee('Yesterday at work')
        ->set('newDiaryBody', 'Two days ago')
        ->call('addDiaryEntry');

    expect(DiaryEntry::whereDate('date', '2026-11-05')->sole()->body)->toBe('Two days ago');
});

test('the add page adds to today and lists today\'s notes', function () {
    DiaryEntry::create(['date' => '2026-11-06', 'area' => DiaryEntry::WORK, 'body' => 'Yesterday at work']);

    $this->get(route('diary.add'))->assertOk()->assertSee('What did you do?');

    Livewire::test(Add::class)
        ->assertSet('date', '2026-11-07')
        ->assertDontSee('Yesterday at work')
        ->set('newDiaryBody', 'Stand-up, then a long review')
        ->call('addDiaryEntry')
        ->assertSee('Stand-up, then a long review');

    expect(DiaryEntry::whereDate('date', '2026-11-07')->sole()->area)->toBe(DiaryEntry::WORK);
});

test('the diary lists notes grouped by day, newest day first', function () {
    DiaryEntry::create(['date' => '2025-06-01', 'area' => DiaryEntry::FAMILY, 'body' => 'Beach day']);
    DiaryEntry::create(['date' => '2026-11-06', 'area' => DiaryEntry::FAMILY, 'body' => 'Board games']);
    DiaryEntry::create(['date' => '2026-11-06', 'area' => DiaryEntry::WORK, 'body' => 'Planning meeting']);

    $this->get(route('diary.history'))->assertOk()->assertSee('Diary');

    Livewire::test(History::class)
        ->assertSeeInOrder(['Friday 6 November 2026', 'Planning meeting', 'Board games', 'Sunday 1 June 2025', 'Beach day'])
        ->assertSee('3 notes')
        ->assertSeeHtml(e(route('day.backdate', ['date' => '2026-11-06', 'step' => 'diary'])));
});

test('the diary can be searched and filtered by area and year', function () {
    DiaryEntry::create(['date' => '2025-06-01', 'area' => DiaryEntry::FAMILY, 'body' => 'Swimming at the lido']);
    DiaryEntry::create(['date' => '2026-07-01', 'area' => DiaryEntry::WORK, 'body' => 'Swimming lessons booked for the team day']);
    DiaryEntry::create(['date' => '2026-07-01', 'area' => DiaryEntry::FAMILY, 'body' => 'Tea at Nan\'s']);

    Livewire::test(History::class)
        ->set('search', 'swimming')
        ->assertSee('Swimming at the lido')
        ->assertSee('Swimming lessons booked')
        ->assertDontSee('Tea at Nan')
        ->set('search', '')
        ->set('area', DiaryEntry::FAMILY)
        ->assertSee('Swimming at the lido')
        ->assertSee('Tea at Nan')
        ->assertDontSee('Swimming lessons booked')
        ->set('year', '2026')
        ->assertDontSee('Swimming at the lido')
        ->assertSee('1 note');
});

test('the diary paginates by day, so a day is never split', function () {
    foreach (range(1, 16) as $day) {
        DiaryEntry::create(['date' => sprintf('2026-10-%02d', $day), 'area' => DiaryEntry::WORK, 'body' => sprintf('Work note day-%02d', $day)]);
        DiaryEntry::create(['date' => sprintf('2026-10-%02d', $day), 'area' => DiaryEntry::FAMILY, 'body' => sprintf('Family note day-%02d', $day)]);
    }

    $component = Livewire::test(History::class);

    expect($component->get('days')->total())->toBe(16)
        ->and($component->get('days')->count())->toBe(15);

    $component->assertSee('Work note day-16')->assertSee('Family note day-02')->assertDontSee('day-01');
});

test('invalid filters fall back to all, and an empty diary says so', function () {
    Livewire::withQueryParams(['year' => 'nonsense', 'area' => 'holiday'])
        ->test(History::class)
        ->assertSet('year', '')
        ->assertSet('area', '')
        ->assertSee('Nothing in the diary yet.');
});
