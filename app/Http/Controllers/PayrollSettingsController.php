<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\PayrollAdjustment;
use App\Models\PayrollSetting;
use App\Services\Payroll\Access;
use App\Services\Payroll\PolicyChanges;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PayrollSettingsController extends Controller
{
    public function index()
    {
        return view('payroll-settings.index', ['policy' => PayrollSetting::current(), 'sources' => config('payroll.sources'), 'employees' => Employee::orderBy('last_name')->get(), 'adjustments' => PayrollAdjustment::latest()->limit(100)->get(), 'audits' => DB::table('audit_events')->latest('id')->limit(100)->get()]);
    }

    public function setup(Request $request)
    {
        $request->validate(['return_period'=>'nullable|integer|exists:payroll_periods,id']);
        $policy = PayrollSetting::current();
        // A demo configuration is not a pre-confirmed real company policy.
        if (($policy['compliance'] ?? null) === 'demo') $policy = [];
        return view('payroll-settings.setup', ['policy'=>$policy, 'returnPeriod'=>$request->input('return_period')]);
    }

    public function store(Request $r)
    {
        if ($r->boolean('setup_wizard')) {
            $r->validate(['setup_confirmed'=>'accepted','return_period'=>'nullable|integer|exists:payroll_periods,id']);
        }
        PolicyChanges::save(PolicyChanges::normalize($r->validate(PolicyChanges::rules())), auth()->id());

        if ($r->boolean('setup_wizard')) {
            $destination = $r->filled('return_period') ? route('payroll-periods.show', $r->integer('return_period')) : route('payroll-periods.index');
            return redirect($destination)->with('success','Payroll setup saved. Choose your pay dates, then generate payroll. Existing drafts need a preview before their amounts can be updated.');
        }
        return back()->with('success', 'New policy version saved. Recalculate and review affected drafts before approval.');
    }

    public function adjustment(Request $r)
    {
        Access::check('payroll');
        PolicyChanges::addAdjustment($r->validate(PolicyChanges::adjustmentRules()), auth()->id());

        return back()->with('success', 'Documented adjustment saved. Recurring amounts apply once per overlapping cutoff. Preview recalculation before changing any existing drafts.');
    }
}
