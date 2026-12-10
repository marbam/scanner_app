<?php

use App\Livewire\Dashboard\Index as Dashboard;
use App\Livewire\Games\Deals;
use App\Models\User;
use App\Models\WishlistGame;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

test('the page loads from its route', function () {
    $this->get(route('games.deals'))->assertOk()->assertSee('Wishlist deals');
});

test('shows games on sale by default, best deals first', function () {
    WishlistGame::factory()->onSale(price: 750, cut: 50)->create(['name' => 'Half price']);
    WishlistGame::factory()->onSale(price: 999, cut: 25, low: true)->create(['name' => 'Lowest ever']);
    WishlistGame::factory()->onSale(price: 250, cut: 90)->create(['name' => 'Ninety off']);
    WishlistGame::factory()->create(['name' => 'Full price']);

    Livewire::test(Deals::class)
        ->assertSeeInOrder(['Lowest ever', 'All-time low', '£9.99', 'Ninety off', '-90%', '£2.50', 'Half price'])
        ->assertDontSee('Full price');
});

test('filters to all-time lows or the whole wishlist', function () {
    WishlistGame::factory()->onSale(cut: 50)->create(['name' => 'Plain discount']);
    WishlistGame::factory()->onSale(cut: 50, low: true)->create(['name' => 'At its low']);
    WishlistGame::factory()->create(['name' => 'Full price', 'history_low' => 499]);

    Livewire::test(Deals::class)
        ->set('show', 'lows')
        ->assertSee('At its low')
        ->assertDontSee('Plain discount')
        ->assertDontSee('Full price')
        ->set('show', 'all')
        ->assertSee('Full price')
        ->assertSee('lowest ever £4.99');
});

test('searches by name and sorts by price', function () {
    WishlistGame::factory()->onSale(price: 1500, cut: 50)->create(['name' => 'Into the Breach']);
    WishlistGame::factory()->onSale(price: 300, cut: 50)->create(['name' => 'Breach Protocol']);
    WishlistGame::factory()->onSale(price: 100, cut: 50)->create(['name' => 'Celeste']);

    Livewire::test(Deals::class)
        ->set('search', 'breach')
        ->set('sort', 'price')
        ->assertSeeInOrder(['Breach Protocol', 'Into the Breach'])
        ->assertDontSee('Celeste');
});

test('ignores unknown filter values from the URL', function () {
    Livewire::withQueryParams(['show' => 'nope', 'sort' => 'nope'])
        ->test(Deals::class)
        ->assertSet('show', 'sale')
        ->assertSet('sort', 'best');
});

test('the dashboard summarises deals and lists only the top few', function () {
    WishlistGame::factory()->onSale(cut: 20, low: true)->create(['name' => 'Low one']);

    foreach (range(1, 5) as $i) {
        WishlistGame::factory()->onSale(cut: 10 * $i)->create(['name' => "Sale game {$i}"]);
    }

    Livewire::test(Dashboard::class)
        ->assertSee('6 wishlist games on sale')
        ->assertSee('1 at an all-time low')
        ->assertSeeInOrder(['Low one', 'Sale game 5', 'Sale game 4'])
        ->assertDontSee('Sale game 3');
});

test('the dashboard hides the deals card when there is no wishlist', function () {
    Livewire::test(Dashboard::class)->assertDontSee('Wishlist deals');
});
