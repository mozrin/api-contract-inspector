<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inspector\ClientTest;
use Inspector\Document;
use Inspector\Inspector;
use Inspector\InvalidDocument;

final class InspectorController extends Controller
{
    public function index(Request $request): Response
    {
        return $this->workspace($request, ['baseline' => '', 'candidate' => '']);
    }

    public function compare(Request $request, Inspector $inspector): Response
    {
        $inputs = [];
        $errors = [];
        foreach (['baseline', 'candidate'] as $side) {
            $input = $request->input($side);
            $inputs[$side] = is_string($input) ? $input : '';
            try {
                new Document($inputs[$side]);
            } catch (InvalidDocument $error) {
                $errors[$side] = $error;
            }
        }
        $report = null;
        if (!$errors) {
            try {
                $report = $inspector->compare($inputs['baseline'], $inputs['candidate']);
            } catch (InvalidDocument $error) {
                $errors['comparison'] = $error;
            }
        }
        return $this->workspace($request, $inputs, $errors, $report);
    }

    private function workspace(Request $request, array $inputs, array $errors = [], ?\Inspector\Report $report = null): Response
    {
        $locale = $request->query('lang', $request->cookie('language', 'en'));
        app()->setLocale(in_array($locale, ['en', 'th', 'ar'], true) ? $locale : 'en');

        $examples = [];
        foreach (array_keys($inputs) as $side) {
            $examples[$side] = file_get_contents(base_path("engine/tests/fixtures/$side.json"));
        }
        $findings = $report?->findings() ?? [];
        $tests = array_map(ClientTest::generate(...), $findings);
        return response()->view('features.inspector.workspace.index',
            compact('inputs', 'errors', 'report', 'examples', 'findings', 'tests'), $errors ? 422 : 200)
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Content-Type-Options', 'nosniff')
            ->header('Referrer-Policy', 'no-referrer')
            ->cookie('language', app()->getLocale(), 525600);
    }
}
