<?php

namespace Modules\System\App\Http\Controllers\Frontend;

use Illuminate\Contracts\View\View;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\View as ViewFacade;
use Starship\Core\Theme\ThemeLoader;

class HomeController extends Controller
{
    public function index(ThemeLoader $themes): View
    {
        if (! $themes->registered()) {
            $themes->register('frontend');
        }

        $themeView = $themes->view('home');
        if (ViewFacade::exists($themeView)) {
            return view($themeView);
        }

        return view('system::pages.home');
    }
}
