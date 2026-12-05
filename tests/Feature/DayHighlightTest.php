<?php

use App\Livewire\Day\Backdate;
use App\Livewire\Day\Index as Day;
use App\Livewire\Highlights\Add;
use App\Models\DayHighlight;
use App\Models\User;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    $this->travelTo(now()->setDate(2026, 11, 7)->setTime(12, 0));
});

test('the diary step moves on to the highlight step', function () {
    Livewire::test(Day::class)
        ->call('goTo', 'diary')
        ->assertSee('Skip, on to highlights')
        ->call('goTo', 'highlight')
        ->assertSee('What was the highlight of today?');
});

test('several highlights can be added for a day and are shown in the summary', function () {
    Livewire::test(Day::class)
        ->call('goTo', 'highlight')
        ->set('newHighlight', "  Saw a kingfisher by the river.\n")
        ->call('addHighlight')
        ->assertSet('newHighlight', '')
        ->assertSee('Another highlight?')
        ->set('newHighlight', 'A good pub lunch')
        ->call('addHighlight')
        ->call('goTo', 'done')
        ->assertSeeInOrder(['Saw a kingfisher by the river.', 'A good pub lunch']);

    expect(DayHighlight::orderBy('id')->pluck('body')->all())->toBe(['Saw a kingfisher by the river.', 'A good pub lunch'])
        ->and(DayHighlight::whereDate('date', '2026-11-07')->count())->toBe(2);
});

test('an empty add box adds nothing', function () {
    Livewire::test(Day::class)->set('newHighlight', '   ')->call('addHighlight');

    expect(DayHighlight::count())->toBe(0);
});

test('the done button says Skip only when there is nothing written', function () {
    $component = Livewire::test(Day::class)
        ->call('goTo', 'highlight')
        ->assertSee('Skip, all done');

    DayHighlight::create(['date' => '2026-11-07', 'body' => 'Already one']);

    $component->call('goTo', 'highlight')
        ->assertSee('All done')
        ->assertDontSee('Skip, all done')
        // The label switches to "Save, all done" in the browser as soon as anything is typed.
        ->assertSeeHtml('Save, all done');
});

test('the done button saves a highlight left in the box', function () {
    Livewire::test(Day::class)
        ->call('goTo', 'highlight')
        ->set('newHighlight', 'Typed but not added')
        ->call('addHighlight')
        ->call('goTo', 'done')
        ->assertSet('step', 'done');

    expect(DayHighlight::sole()->body)->toBe('Typed but not added');
});

test('a highlight can be edited, and clearing it on edit deletes it', function () {
    $highlight = DayHighlight::create(['date' => '2026-11-07', 'body' => 'First go']);

    $component = Livewire::test(Day::class)
        ->call('editHighlight', $highlight->id)
        ->assertSet('editingHighlightBody', 'First go')
        ->set('editingHighlightBody', 'Second go')
        ->call('saveHighlight')
        ->assertSet('editingHighlightId', null);

    expect($highlight->fresh()->body)->toBe('Second go');

    $component->call('editHighlight', $highlight->id)->set('editingHighlightBody', '  ')->call('saveHighlight');

    expect(DayHighlight::count())->toBe(0);
});

test('a highlight can be deleted, but only from its own day', function () {
    $today = DayHighlight::create(['date' => '2026-11-07', 'body' => 'Today']);
    $other = DayHighlight::create(['date' => '2026-11-01', 'body' => 'Another day']);

    Livewire::test(Day::class)
        ->call('deleteHighlight', $other->id)
        ->call('editHighlight', $other->id)
        ->assertSet('editingHighlightId', null)
        ->call('deleteHighlight', $today->id);

    expect(DayHighlight::pluck('body')->all())->toBe(['Another day']);
});

test('a highlight that is too long is refused', function () {
    Livewire::test(Day::class)
        ->set('newHighlight', str_repeat('a', DayHighlight::MAX_LENGTH + 1))
        ->call('addHighlight')
        ->assertHasErrors('newHighlight');

    expect(DayHighlight::count())->toBe(0);
});

test('backdating shows and adds highlights for the chosen date', function () {
    DayHighlight::create(['date' => '2026-11-06', 'body' => 'Yesterday was good']);
    DayHighlight::create(['date' => '2026-11-05', 'body' => 'Two days ago']);

    Livewire::test(Backdate::class)
        ->call('goTo', 'highlight')
        ->assertSet('date', '2026-11-06')
        ->assertSee('Yesterday was good')
        ->call('previousDay')
        ->assertSee('Two days ago')
        ->assertDontSee('Yesterday was good')
        ->call('previousDay')
        ->assertSee('What was the highlight of that day?')
        ->set('newHighlight', 'Three days ago')
        ->call('addHighlight');

    expect(DayHighlight::whereDate('date', '2026-11-04')->sole()->body)->toBe('Three days ago')
        ->and(DayHighlight::count())->toBe(3);
});

test('changing the date drops a half-written highlight', function () {
    Livewire::test(Backdate::class)
        ->set('newHighlight', 'Meant for yesterday')
        ->call('previousDay')
        ->assertSet('newHighlight', '');
});

test('backdate opens on the date in the URL, and refuses future or invalid ones', function () {
    DayHighlight::create(['date' => '2026-10-01', 'body' => 'An October day']);

    Livewire::withQueryParams(['date' => '2026-10-01', 'step' => 'highlight'])
        ->test(Backdate::class)
        ->assertSet('date', '2026-10-01')
        ->assertSet('step', 'highlight')
        ->assertSee('An October day')
        ->assertSee('Another highlight?');

    Livewire::withQueryParams(['date' => '2027-01-01'])->test(Backdate::class)->assertSet('date', '2026-11-07');
    Livewire::withQueryParams(['date' => 'nonsense'])->test(Backdate::class)->assertSet('date', '2026-11-07');
});

test('the add highlight page adds to today and lists today\'s highlights', function () {
    DayHighlight::create(['date' => '2026-11-06', 'body' => 'Yesterday']);
    DayHighlight::create(['date' => '2026-11-07', 'body' => 'Morning coffee in the sun']);

    $this->get(route('highlights.add'))->assertOk()->assertSee('Add highlight');

    Livewire::test(Add::class)
        ->assertSet('date', '2026-11-07')
        ->assertSee('Morning coffee in the sun')
        ->assertDontSee('Yesterday')
        ->set('newHighlight', 'Kids made me laugh at tea')
        ->call('addHighlight')
        ->assertSee('Kids made me laugh at tea');

    expect(DayHighlight::whereDate('date', '2026-11-07')->count())->toBe(2);
});

test('the add highlight page uses the UK date, and its date cannot be changed', function () {
    $this->travelTo(now()->setDate(2026, 7, 1)->setTime(23, 30)); // 00:30 on 2 July in BST

    Livewire::test(Add::class)->assertSet('date', '2026-07-02');

    expect(fn () => Livewire::test(Add::class)->set('date', '2026-06-01'))
        ->toThrow(CannotUpdateLockedPropertyException::class);
});

test('guests cannot reach the add highlight page', function () {
    auth()->logout();

    $this->get(route('highlights.add'))->assertRedirect(route('login'));
});

test('the next-step button labels are never baked into Alpine expressions', function () {
    // Alpine doesn't re-read a directive's expression when Livewire re-renders,
    // so a label baked into x-text on first load stuck on "Skip" even after an
    // entry was added. Saved-state labels must be plain server-rendered text.
    $alpineExpressions = function (string $html): string {
        preg_match_all('/\sx-(?:text|show|html|bind:[\w-]+)="([^"]*)"/', $html, $matches);

        return html_entity_decode(implode("\n", $matches[1]));
    };

    $component = Livewire::test(Day::class)->call('goTo', 'highlight');
    expect($alpineExpressions($component->html()))->not->toContain('Skip')->not->toContain('done');

    $component->set('newHighlight', 'A highlight')->call('addHighlight')->assertSee('All done')->assertDontSee('Skip, all done');
    expect($alpineExpressions($component->html()))->not->toContain('Skip')->not->toContain('done');

    $component->call('goTo', 'diary');
    expect($alpineExpressions($component->html()))->not->toContain('Skip')->not->toContain('highlights');

    $component->set('newDiaryBody', 'A note')->call('addDiaryEntry')->assertSee('On to highlights')->assertDontSee('Skip, on to highlights');
    expect($alpineExpressions($component->html()))->not->toContain('Skip')->not->toContain('highlights');
});
