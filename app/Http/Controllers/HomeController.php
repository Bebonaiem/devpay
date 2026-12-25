<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\Faq;
use App\Models\Product;
use App\Models\Testimonial;
use App\Services\ServerManager;
use Illuminate\Support\Facades\Cache;

class HomeController extends Controller
{
    public function index()
    {
        $products = Product::query()->with('prices')
            ->where('active', true)->orderBy('sort')->orderBy('id')
            ->take(9)->get();

        $audiences = ['all'];

        if (auth()->check()) {
            $audiences[] = 'clients';
        }

        $announcementsQuery = Announcement::visible()->whereIn('audience', $audiences);

        if (auth()->check()) {
            $announcementsQuery->whereDoesntHave('dismissedBy', fn ($q) => $q->whereKey(auth()->id()));
        }

        $announcements = $announcementsQuery->take(5)->get();
        $faqs = Faq::query()->where('active', true)->orderBy('sort')->take(8)->get();
        $testimonials = Testimonial::query()->where('active', true)->orderBy('sort')->take(12)->get();

        return view('home', compact('products', 'announcements', 'faqs', 'testimonials'));
    }

    /** Persistently dismiss an announcement for the signed-in user. */
    public function dismiss(Announcement $announcement)
    {
        $announcement->dismissedBy()->syncWithoutDetaching(auth()->id());

        return back();
    }

    public function status(ServerManager $servers)
    {
        $nodes = Cache::remember('status.nodes', 300, function () use ($servers) {
            $all = [];

            foreach ($servers->all()->where('enabled', true) as $meta) {
                try {
                    $driver = $servers->find($meta['slug']);

                    foreach ($driver->nodeStatus() as $node) {
                        $all[] = array_merge($node, ['server' => $meta['name']]);
                    }
                } catch (\Throwable) {
                    $all[] = ['server' => $meta['name'], 'node' => $meta['name'], 'online' => false, 'detail' => 'unreachable'];
                }
            }

            return $all;
        });

        return view('status', compact('nodes'));
    }
}
