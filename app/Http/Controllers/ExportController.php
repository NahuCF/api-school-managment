<?php

namespace App\Http\Controllers;

use App\Exports\PolizaExport;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class ExportController extends Controller
{
    public function poliza(Request $request)
    {
        $month = $request->query('month');

        if (! is_string($month) || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            return $this->error('The month must use the YYYY-MM format.', 'invalid_month');
        }

        return Excel::download(new PolizaExport($month), "poliza-{$month}.xlsx");
    }
}
