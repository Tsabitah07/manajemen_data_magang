<?php

use App\Models\Internship;

test('it generates internship IDs in the expected format', function () {
    expect(Internship::generateUniqueId())
        ->toMatch('/^IN-\d{14}-\d{4}$/');
});
