<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CoachResource;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;

class ProfileController extends Controller
{
    public function show(Request $request): CoachResource
    {
        return new CoachResource($request->user());
    }

    public function update(Request $request): CoachResource
    {
        $coach = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'business_name' => ['nullable', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('coaches', 'email')->ignore($coach->id)],
            'timezone' => ['required', 'timezone:all_with_bc'],
            'unit_system' => ['required', Rule::in(['metric', 'imperial'])],
        ]);
        $data['email'] = Str::lower($data['email']);

        $coach->update($data);

        return new CoachResource($coach);
    }

    public function updatePassword(Request $request): Response
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password:web'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        $request->user()->update(['password' => $data['password']]);

        return response()->noContent();
    }
}
