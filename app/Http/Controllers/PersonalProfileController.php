<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\MobileHrisController;
use App\Http\Requests\PersonalProfileRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PersonalProfileController extends Controller
{
    public function edit(Request $request): View
    {
        $employee = $request->user()->employee ?? abort(403);

        return view('hris::employees.personal', compact('employee'));
    }

    public function update(PersonalProfileRequest $request): RedirectResponse
    {
        $request->saveProfile();

        return back()->with('status', 'Kontak dan data pribadi disimpan.');
    }

    public function mobile(PersonalProfileRequest $request): JsonResponse
    {
        $request->saveProfile();

        return response()->json([
            'message' => 'Kontak dan data pribadi disimpan.',
            'data' => MobileHrisController::profile($request->user()),
        ]);
    }
}
