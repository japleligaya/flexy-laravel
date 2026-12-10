<?php

use App\Http\Controllers\Api\AgentAssistantReportsController;
use App\Http\Middleware\AgentIntegrationToken;
use App\Http\Middleware\LocalAssistantApi;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/integrations/agent/assistant')
    ->middleware([LocalAssistantApi::class, AgentIntegrationToken::class])
    ->controller(AgentAssistantReportsController::class)
    ->group(function () {
        Route::get('/attendance-summary', 'attendance');
        Route::get('/employee-summary', 'employees');
        Route::get('/leave/balances', 'leaveBalances');
        Route::get('/leave/requests', 'leaveRequests');
        Route::get('/leave/summary', 'leaveSummary');
        Route::get('/payroll/{payrollPeriod}', 'payroll')->whereNumber('payrollPeriod');
        Route::get('/payroll/{payrollPeriod}/entries/{payrollEntry}', 'calculation')->whereNumber(['payrollPeriod', 'payrollEntry']);
        Route::get('/payroll/{payrollPeriod}/audit-events', 'events')->whereNumber('payrollPeriod');
    });
