<?php

namespace App\Http\Controllers;

use App\Models\CancellationRequest;
use App\Models\Product;
use App\Models\Service;
use App\Services\BillingService;
use App\Services\GatewayManager;
use App\Services\NotificationService;
use App\Services\ProvisioningService;
use App\Services\Pterodactyl\PterodactylClient;
use App\Services\ServerManager;
use Illuminate\Http\Request;

class ServiceController extends Controller
{
    public function index()
    {
        $services = auth()->user()->services()->with('product')->latest()->paginate(15);

        return view('services.index', compact('services'));
    }

    public function show(Service $service)
    {
        abort_unless($service->user_id === auth()->id(), 403);
        $service->load('product', 'invoices', 'serviceConfigs');

        $panelUrl = null;

        try {
            $driver = app(ServerManager::class)->find($service->server_type);

            if ($driver) {
                $panelUrl = $driver->loginUrl($service, $service->product->settings ?? [], $service->properties ?? []);
            }
        } catch (\Throwable) {
            $panelUrl = null;
        }

        return view('services.show', compact('service', 'panelUrl'));
    }

    public function renew(Service $service, BillingService $billing)
    {
        abort_unless($service->user_id === auth()->id(), 403);

        $invoice = $billing->createRenewalInvoice($service);

        return redirect()->route('invoices.show', $invoice);
    }

    public function upgradeForm(Service $service)
    {
        abort_unless($service->user_id === auth()->id(), 403);
        $service->load('product.prices');

        $plans = Product::query()->with('prices')
            ->where('active', true)
            ->where('server_type', $service->server_type)
            ->whereKeyNot($service->product_id)
            ->get();

        return view('services.upgrade', compact('service', 'plans'));
    }

    public function upgrade(Request $request, Service $service, BillingService $billing, ProvisioningService $provisioning)
    {
        abort_unless($service->user_id === auth()->id(), 403);

        $data = $request->validate(['product_id' => ['required', 'exists:products,id']]);

        $newProduct = Product::with('prices')->where('active', true)->findOrFail($data['product_id']);

        abort_unless($newProduct->server_type === $service->server_type, 422, 'New plan must be the same server type.');
        abort_unless($newProduct->priceFor($service->cycle), 422, 'New plan does not offer your billing cycle.');

        $invoice = $billing->createUpgradeInvoice($service, $newProduct);

        // Wallet payment fulfills (and upgrades) immediately.
        if ($request->boolean('use_wallet') && $billing->payWithWallet($request->user(), $invoice)) {
            return redirect()->route('services.show', $service)->with('status', __('Upgraded.'));
        }

        $gateway = app(GatewayManager::class)->enabled()->first();
        abort_if(! $gateway, 422, 'No payment gateway available.');

        return redirect()->away(app(GatewayManager::class)->find($gateway['slug'])->pay($invoice));
    }

    public function power(Request $request, Service $service)
    {
        abort_unless($service->user_id === auth()->id(), 403);
        abort_unless($service->isActive(), 422, __('Service is not active.'));

        $data = $request->validate([
            'signal' => ['required', 'in:start,restart,stop,kill'],
        ]);

        try {
            $driver = app(ServerManager::class)->find($service->server_type);
            if ($driver && method_exists($driver, 'powerAction')) {
                $driver->powerAction($service, $data['signal']);
            } elseif ($service->server_type === 'pterodactyl') {
                $identifier = $service->properties['ptero_identifier'] ?? null;
                abort_unless($identifier, 422, __('Server identifier not found.'));
                (new PterodactylClient)->power($identifier, $data['signal']);
            } else {
                abort(422, __('Power actions not supported for this service.'));
            }
        } catch (\Throwable $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        $signalMessages = [
            'start' => __('Server starting…'),
            'restart' => __('Server restarting…'),
            'stop' => __('Server stopping…'),
            'kill' => __('Server killed.'),
        ];

        return back()->with('status', $signalMessages[$data['signal']] ?? __('Power signal sent.'));
    }

    public function reinstall(Service $service, ProvisioningService $provisioning)
    {
        abort_unless($service->user_id === auth()->id() && $service->ptero_server_id, 403);

        try {
            (new PterodactylClient)->reinstall((int) $service->ptero_server_id);
        } catch (\Throwable $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return back()->with('status', __('Reinstall started.'));
    }

    public function cancelForm(Service $service)
    {
        abort_unless($service->user_id === auth()->id(), 403);
        abort_if(in_array($service->status, [Service::STATUS_TERMINATED, Service::STATUS_PENDING], true), 422);

        $existing = CancellationRequest::query()
            ->where('service_id', $service->id)->where('status', 'pending')->first();

        return view('services.cancel', compact('service', 'existing'));
    }

    public function cancel(Request $request, Service $service)
    {
        abort_unless($service->user_id === auth()->id(), 403);
        abort_if(in_array($service->status, [Service::STATUS_TERMINATED, Service::STATUS_PENDING], true), 422);

        $data = $request->validate([
            'reason' => ['required', 'in:'.implode(',', CancellationRequest::REASONS)],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $existing = CancellationRequest::query()
            ->where('service_id', $service->id)->where('status', 'pending')->first();

        abort_if($existing, 422, 'A cancellation request is already pending.');

        $cancellation = CancellationRequest::query()->create([
            'service_id' => $service->id,
            'user_id' => auth()->id(),
            'reason' => $data['reason'],
            'note' => $data['note'] ?? null,
            'status' => 'pending',
        ]);

        app(NotificationService::class)->send('cancellation.requested', $request->user(), [
            'service' => $service,
        ]);

        return redirect()->route('services.show', $service)
            ->with('status', __('Cancellation requested. We will confirm by email.'));
    }
}
