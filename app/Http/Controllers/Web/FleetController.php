<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Api\V1\FleetController as FleetApi;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Fail;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The fleet owner's view of the business. */
class FleetController extends Controller
{
    public function index(Request $request, FleetApi $api): View
    {
        $fleet = $request->user()->fleet()->with('drivers.user', 'vehicles.category')->firstOrFail();

        return view('app.fleet', [
            'fleet' => $fleet,
            'date' => $request->date('date') ?? today(),
            'operations' => $api->operations($request)['data'],
            'earnings' => $api->earnings($request)['data'],
        ]);
    }

    public function addDriver(Request $request): RedirectResponse
    {
        $phone = PhoneNumber::normalize($request->input('phone'));
        Fail::unless((bool) $phone, 'phone', 'Enter a valid Bangladeshi mobile number.');

        $driver = User::where('phone', $phone)->first();
        Fail::unless($driver && $driver->hasAnyRole(['hired_driver', 'driver']), 'phone', 'No verified driver has this phone number.');

        $request->user()->fleet->drivers()->updateOrCreate(['user_id' => $driver->id], ['status' => 'active']);

        return back()->with('success', __(':name was added to your fleet.', ['name' => $driver->name]));
    }

    public function removeDriver(Request $request, User $driver): RedirectResponse
    {
        $request->user()->fleet->drivers()->where('user_id', $driver->id)->update(['status' => 'removed']);

        return back()->with('success', __('Driver removed from your fleet.'));
    }
}
