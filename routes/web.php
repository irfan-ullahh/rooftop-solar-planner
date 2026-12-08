<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;

Route::get('/', function () {
    return view('solar/index');
});

Route::post('/proposal/print', function (Request $request) {
    $raw = $request->input('payload');
    $data = is_string($raw) ? json_decode($raw, true) : null;

    if (! is_array($data) || empty($data['roof_polygon']) || count($data['roof_polygon']) < 3) {
        abort(422, 'Valid roof survey payload is required to generate a proposal.');
    }

    return view('solar.proposal', [
        'survey' => $data,
        'generatedAt' => now()->format('d M Y, h:i A'),
        'referenceNo' => 'SV-' . now()->format('Ymd') . '-' . strtoupper(substr(md5(json_encode($data['roof_polygon'])), 0, 5)),
    ]);
})->name('proposal.print');
