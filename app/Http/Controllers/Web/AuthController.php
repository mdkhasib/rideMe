<?php

namespace App\Http\Controllers\Web;

use App\Actions\Auth\CheckOtp;
use App\Actions\Auth\RequestOtp;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Website sign-up and sign-in: phone number + password, with the phone confirmed by SMS code. */
class AuthController extends Controller
{
    public const ACCOUNT_TYPES = ['passenger', 'driver', 'fleet_owner', 'rental_owner'];

    public function showRegister(Request $request): View
    {
        $type = in_array($request->query('as'), self::ACCOUNT_TYPES, true) ? $request->query('as') : 'passenger';

        return view('auth.register', ['selected' => $type]);
    }

    public function register(Request $request, RequestOtp $requestOtp): RedirectResponse
    {
        $request->merge(['phone' => PhoneNumber::normalize($request->input('phone')) ?? $request->input('phone')]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'regex:/^\+8801[3-9]\d{8}$/', 'unique:users,phone'],
            'gender' => ['required', Rule::in(['male', 'female', 'other'])],
            'account_type' => ['required', Rule::in(self::ACCOUNT_TYPES)],
            'password' => ['required', 'confirmed', Password::min(8)],
            'terms' => ['accepted'],
        ], [
            'phone.regex' => __('Enter a valid Bangladeshi mobile number.'),
            'phone.unique' => __('This number already has an account. Sign in instead.'),
        ]);

        $user = User::create(['phone' => $data['phone'], 'name' => $data['name'], 'gender' => $data['gender']]);
        $user->forceFill(['password' => $data['password']])->save();
        $user->assignRole('passenger');

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('apply_as', $data['account_type']);
        $this->sendCode($request, $requestOtp);

        return redirect()->route('verify.show');
    }

    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate(['phone' => ['required', 'string'], 'password' => ['required', 'string']]);
        $phone = PhoneNumber::normalize($data['phone']) ?? $data['phone'];

        if (! Auth::attempt(['phone' => $phone, 'password' => $data['password']], $request->boolean('remember'))) {
            throw ValidationException::withMessages(['phone' => __('The phone number or password is wrong.')]);
        }

        if (! $request->user()->isActive()) {
            Auth::logout();

            throw ValidationException::withMessages(['phone' => __('This account is suspended. Contact support.')]);
        }

        $request->session()->regenerate();

        return redirect()->intended(route('app.dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    public function showVerify(Request $request): View|RedirectResponse
    {
        if ($request->user()->phone_verified_at) {
            return redirect()->route('app.dashboard');
        }

        return view('auth.verify');
    }

    public function verify(Request $request, CheckOtp $checkOtp): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:'.config('rideme.otp.length')]]);
        $user = $request->user();

        $checkOtp->handle($user->phone, $data['code']);
        $user->forceFill(['phone_verified_at' => now()])->save();

        $applyAs = $request->session()->pull('apply_as', 'passenger');

        return $applyAs === 'passenger'
            ? redirect()->route('app.dashboard')->with('success', __('Welcome to RideMe. Your number is confirmed.'))
            : redirect()->route('app.verification', ['apply' => $applyAs])->with('success', __('Your number is confirmed. Finish your application below.'));
    }

    public function resend(Request $request, RequestOtp $requestOtp): RedirectResponse
    {
        $this->sendCode($request, $requestOtp, report: true);

        return back();
    }

    /** Text a code to the signed-in user. On a development machine the code is also shown on the page. */
    private function sendCode(Request $request, RequestOtp $requestOtp, bool $report = false): void
    {
        try {
            $code = $requestOtp->handle($request->user()->phone, $request->ip());
        } catch (ValidationException $e) {
            if ($report) {
                throw $e;
            }

            return;
        }

        if (config('rideme.otp.expose_code') && ! app()->isProduction()) {
            $request->session()->flash('dev_code', $code);
        }
        $request->session()->flash('success', __('We sent a 6-digit code to your phone.'));
    }
}
