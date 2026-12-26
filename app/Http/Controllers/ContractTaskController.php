<?php

namespace App\Http\Controllers;

use App\Models\Contract;
use App\Models\User;
use App\Tasks\SuiteTasks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * "Send as a task": a contract's deadline as a task in another app of JSP-IT Business Suite (see App\Tasks\SuiteTasks).
 * The form is on the contract's page (`?task=<type>:<date>`); this sends the chosen deadline to the chosen target. Only
 * with single sign-on and SUITE_TASK_URLS, for the people who may change the contract, while it is not archived.
 */
class ContractTaskController extends Controller
{
    public function store(Request $request, Contract $contract, SuiteTasks $tasks): RedirectResponse
    {
        abort_unless(SuiteTasks::enabled(), 404);
        $user = $request->user();
        abort_unless($user instanceof User && SuiteTasks::allowed($user, $contract), 403);

        $deadline = SuiteTasks::find($contract, $request->input('deadline'));
        if ($deadline === null) {
            return redirect()->to(route('contracts.show', $contract).'#deadlines-heading')->with('error', __('tasks.gone'));
        }
        $back = route('contracts.show', ['contract' => $contract, 'task' => SuiteTasks::key($deadline)]).'#send-task';
        $choice = $request->input('target');
        // "<app>/<target id>": an app id has no slash, nor has a target id.
        if (! is_string($choice) || preg_match('#^([a-z0-9-]{1,40})/([A-Za-z0-9_.:-]{1,80})$#', $choice, $m) !== 1) {
            return redirect()->to($back)->with('task_failure', ['state' => 'choose', 'app' => '']);
        }

        $result = $tasks->send($request, $contract, $deadline, $m[1], $m[2]);
        if ($result['state'] !== SuiteTasks::OK || $result['task'] === null) {
            return redirect()->to($back)->with('task_failure', ['state' => $result['state'], 'app' => $result['name']]);
        }

        return redirect()->to(route('contracts.show', $contract).'#deadline-'.SuiteTasks::key($deadline))
            ->with('status', __('tasks.sent_done', ['app' => $result['task']->appName(), 'title' => $result['task']->task_title]));
    }
}
