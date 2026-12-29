<?php

use Inspector\Inspector;

it('renders an empty workspace with the sample and locale controls', function () {
    $this->get('/')->assertOk()->assertSee('Load example')->assertSee('Compare contracts');
    $this->get('/?lang=ar')->assertOk()->assertSee('dir="rtl"', false)->assertSee('تحميل المثال');
    $this->get('/?lang=th')->assertOk()->assertSee('โหลดตัวอย่าง');
});

it('returns the exact CLI report and test for the example', function () {
    $baseline = file_get_contents(base_path('engine/tests/fixtures/baseline.json'));
    $candidate = file_get_contents(base_path('engine/tests/fixtures/candidate.json'));
    $report = (new Inspector())->compare($baseline, $candidate);
    $this->post('/compare', compact('baseline', 'candidate'))->assertOk()
        ->assertSee($report->json())->assertSee('verify-priority.php')
        ->assertHeader('Cache-Control', 'no-store, private');
});

it('preserves invalid inputs and escapes markup', function () {
    $this->post('/compare', ['baseline' => '</textarea><script>alert(1)</script>', 'candidate' => '{'])
        ->assertStatus(422)->assertSee('</textarea><script>alert(1)</script>')
        ->assertDontSee('<script>alert(1)</script>', false)->assertSee('Invalid JSON');
});
