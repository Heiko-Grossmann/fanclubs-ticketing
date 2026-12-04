<?php

it('describes the platform on the start page', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('Auswärtsfahrten planen, ohne Zettelwirtschaft')
        ->assertSee('Mitglieder verwalten')
        ->assertSee('Tickets fair vergeben')
        ->assertSee('Zahlungen im Blick')
        ->assertSee('So kommt euer Fanclub an Bord');
});

it('links to the fanclub access request from the start page', function () {
    $html = $this->get('/')->assertOk()->getContent();

    expect(substr_count($html, 'href="'.route('fanclub-request.create').'"'))->toBe(2)
        ->and($html)->toContain('Zugang für meinen Fanclub beantragen');

    $this->get(route('fanclub-request.create'))->assertOk()->assertSee('Zugang für deinen Fanclub anfragen');
});

it('names no football club on the start page', function () {
    $html = mb_strtolower($this->get('/')->getContent());

    foreach (['bayern', 'fcb', 'dortmund', 'bvb'] as $brand) {
        expect($html)->not->toContain($brand);
    }
});
