<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\CheckInForm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The coach's check-in form builder. */
class CheckInFormController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return $this->respond(CheckInForm::forCoach($request->user()));
    }

    /** Saves the whole form. New check-ins use it; ones already sent keep their own copy. */
    public function update(Request $request): JsonResponse
    {
        $request->validate(['fields' => ['required', 'array', 'max:40']]);

        $fields = CheckInForm::normalize($request->input('fields'));

        // Saving exactly the defaults stores nothing, so future improvements to the defaults reach this coach.
        $request->user()->update(['check_in_form' => $fields == CheckInForm::defaults() ? null : $fields]);

        return $this->respond($fields);
    }

    private function respond(array $fields): JsonResponse
    {
        return response()->json([
            'data' => [
                'fields' => $fields,
                'defaults' => CheckInForm::defaults(),
                'is_default' => $fields == CheckInForm::defaults(),
            ],
        ]);
    }
}
