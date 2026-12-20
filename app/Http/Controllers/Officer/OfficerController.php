<?php

namespace App\Http\Controllers\Officer;

use App\Http\Controllers\Controller;
use App\Models\Merchant;
use App\Services\OfficerDesk;
use Illuminate\Http\Request;

/** Base for the Acquiring Officer panel. An officer only ever sees and touches the applications they onboarded. */
abstract class OfficerController extends Controller
{
    protected function desk(): OfficerDesk
    {
        return app(OfficerDesk::class);
    }

    protected function own(Request $request, Merchant $merchant): Merchant
    {
        abort_unless((int) $merchant->onboarded_by === $request->user()->id, 404);

        return $merchant;
    }
}
