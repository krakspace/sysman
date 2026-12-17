<?php

namespace App\Http\Controllers\Sop;

use App\Http\Controllers\Controller;
use App\Services\Sop\SopNumbering;
use App\Services\Sop\SopQueries;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class SopNumberingController extends Controller
{
    public function __invoke(Request $request, SopNumbering $numbering): View
    {
        $usesSimsop = SopQueries::usesSimsop();
        $units = $numbering->overview($usesSimsop);
        $unit = $request->query('unit');
        $preview = is_string($unit) ? ($units[$unit] ?? null) : null;

        return view('administrasi.aturan-penomoran', compact('preview', 'units', 'usesSimsop'));
    }
}
