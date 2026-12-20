<?php

use Inertia\Testing\AssertableInertia as Assert;

it('renders the accreditation evidence workspace through its named web route', function (): void {
    $this->withoutVite();
    $this->get(route('school.accreditation-evidence'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('accreditation-evidence'));
});
