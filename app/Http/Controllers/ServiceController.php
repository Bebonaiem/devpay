<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\CancellationRequest;
use App\Models\Invoice;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ServerInstance;
use App\Models\Service;
use App\Models\ServiceTransfer;
use App\Models\User;
use App\Services\BillingService;
use App\Services\GatewayManager;
use App\Services\NotificationService;
use App\Services\ProvisioningService;
use App\Services\Pterodactyl\PterodactylClient;
use App\Services\ServerManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ServiceController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        $sharedIds = $user->sharedServices()->pluck('service_id');

        $services = Service::query()
            ->with('product')
            ->where(fn ($q) => $q->where('user_id', $user->id)->when($sharedIds->isNotEmpty(), fn ($s) => $s->orWhereIn('id', $sharedIds)))
            ->latest()
            ->paginate(15);

        return view('services.index', compact('services'));
    }

    public function show(Service $service)
    {
        $isOwner = $service->user_id === auth()->id();
        abort_unless($isOwner || $service->allowsMember(auth()->user(), 'view'), 403);
        $service->load('product', 'invoices', 'serviceConfigs', 'members.user');
        $memberAccess = $isOwner ? null : $service->memberFor(auth()->user());

        $serviceInvoices = $service->invoices;

        if ($service->order_item_id) {
            $orderId = OrderItem::query()->whereKey($service->order_item_id)->value('order_id');

            if ($orderId) {
                $orderInvoices = Invoice::query()
                    ->where('user_id', $service->user_id)
                    ->where('order_id', $orderId)
                    ->get();

                $serviceInvoices = $serviceInvoices->merge($orderInvoices)->unique('id');
            }
        }

        $serviceInvoices = $serviceInvoices->sortByDesc('id')->values();

        $panelUrl = null;
        $serviceActions = [];

        try {
            $driver = app(ServerManager::class)->findForService($service, false);

            if ($driver) {
                $panelUrl = $driver->loginUrl($service, $service->product->settings ?? [], $service->properties ?? []);
                $serviceActions = method_exists($driver, 'getServiceActions')
                    ? $driver->getServiceActions($service)
                    : [];
            }
        } catch (\Throwable) {
            $panelUrl = null;
            $serviceActions = [];
        }

        $pendingTransfer = $service->transfers()
            ->whereNull('accepted_at')
            ->whereNull('cancelled_at')
            ->where('expires_at', '>', now())
            ->with('toUser')
            ->latest()
            ->first();

        return view('services.show', compact('service', 'serviceInvoices', 'panelUrl', 'serviceActions', 'pendingTransfer', 'isOwner', 'memberAccess'));
    }

    /** Flip per-service saved-card auto-renewal on or off. */
    public function toggleAutoRenew(Request $request, Service $service)
    {
        abort_unless($service->user_id === auth()->id(), 403);

        if (! in_array($service->status, [Service::STATUS_ACTIVE, Service::STATUS_SUSPENDED], true)) {
            return back()->withErrors(['auto_renew' => __('This service cannot be changed right now.')]);
        }

        $service->update(['auto_renew' => ! $service->auto_renew]);

        ActivityLog::record('service.auto_renew_toggled', $service, ['auto_renew' => $service->auto_renew]);

        return back()->with('status', __('Auto-renew settings saved.'));
    }

    /** Change the billing cycle from the next renewal onward (no proration). */
    public function changeCycle(Request $request, Service $service)
    {
        abort_unless($service->user_id === auth()->id(), 403);

        $data = $request->validate([
            'cycle' => ['required', 'string', 'in:'.implode(',', array_keys(config('devliopay.cycles', [])))],
        ]);

        if (! in_array($service->status, [Service::STATUS_ACTIVE, Service::STATUS_SUSPENDED], true)) {
            return back()->withErrors(['cycle' => __('This service cannot change cycle right now.')]);
        }

        if ($data['cycle'] === $service->cycle) {
            return back()->withErrors(['cycle' => __('You are already on this cycle.')]);
        }

        $service->loadMissing('product');

        if (! $service->product?->priceFor($data['cycle'])) {
            return back()->withErrors(['cycle' => __('This plan does not offer that cycle.')]);
        }

        $pendingRenewal = $service->invoices()
            ->where('type', Invoice::TYPE_RENEWAL)
            ->whereIn('status', [Invoice::STATUS_PENDING, Invoice::STATUS_OVERDUE])
            ->exists();

        if ($pendingRenewal) {
            return back()->withErrors(['cycle' => __('Pay or cancel the pending renewal invoice first.')]);
        }

        $from = $service->cycle;
        $service->update(['cycle' => $data['cycle']]);

        ActivityLog::record('service.cycle_changed', $service, ['from' => $from, 'to' => $data['cycle']]);

        return back()->with('status', __('Billing cycle changed. It applies from the next renewal.'));
    }

    /** Rename the service (panel first when provisioned, then local properties). */
    public function rename(Request $request, Service $service, ProvisioningService $provisioning)
    {
        abort_unless($service->allowsMember(auth()->user(), 'rename'), 403);

        if ($service->status === Service::STATUS_TERMINATED) {
            return back()->withErrors(['rename' => __('This service cannot be renamed right now.')]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
        ]);

        if (! $provisioning->renameServer($service, $data['name'])) {
            return back()->withErrors(['rename' => __('Rename failed on the panel. Please contact support.')]);
        }

        ActivityLog::record('service.renamed', $service, ['name' => trim($data['name'])]);

        return back()->with('status', __('Server renamed.'));
    }

    /** Offer this service to another verified account (acceptance link expires in 72h). */
    public function requestTransfer(Request $request, Service $service)
    {
        abort_unless($service->user_id === auth()->id(), 403);

        if (! in_array($service->status, [Service::STATUS_ACTIVE, Service::STATUS_SUSPENDED], true)) {
            return back()->withErrors(['transfer' => __('This service cannot be transferred right now.')]);
        }

        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        $email = strtolower(trim($data['email']));

        if ($email === strtolower((string) auth()->user()->email)) {
            return back()->withErrors(['transfer' => __('You cannot transfer a service to yourself.')]);
        }

        // The recipient may not have an account yet: the offer is tied
        // to the email address and can be accepted once they register
        // (and verify) with it. Existing accounts are linked directly.
        $recipient = User::query()->where('email', $email)->first();

        $pending = $service->transfers()
            ->whereNull('accepted_at')
            ->whereNull('cancelled_at')
            ->where('expires_at', '>', now())
            ->exists();

        if ($pending) {
            return back()->withErrors(['transfer' => __('A transfer is already pending for this service.')]);
        }

        $token = Str::random(48);

        $transfer = $service->transfers()->create([
            'from_user_id' => auth()->id(),
            'to_user_id' => $recipient?->id,
            'to_email' => $email,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(3),
        ]);

        $mailUser = $recipient ?? new User(['email' => $email, 'name' => Str::before($email, '@')]);

        app(NotificationService::class)->send('service.transfer_requested', $mailUser, [
            'service' => $service,
            'from_name' => auth()->user()->name,
            'accept_url' => route('services.transfer.accept', $token),
            'expires' => $transfer->expires_at->format('Y-m-d'),
        ]);

        return back()->with('status', __('Transfer offer sent to :email.', ['email' => $email]));
    }

    /** Withdraw a pending transfer offer (the acceptance link stops working immediately). */
    public function cancelTransfer(Request $request, Service $service)
    {
        abort_unless($service->user_id === auth()->id(), 403);

        $transfer = $service->transfers()
            ->whereNull('accepted_at')
            ->whereNull('cancelled_at')
            ->where('expires_at', '>', now())
            ->latest()
            ->first();

        if (! $transfer) {
            return back()->withErrors(['transfer' => __('No pending transfer to cancel.')]);
        }

        $transfer->update(['cancelled_at' => now()]);

        $recipient = $transfer->toUser
            ?? new User(['email' => $transfer->to_email, 'name' => Str::before((string) $transfer->to_email, '@')]);

        app(NotificationService::class)->send('service.transfer_cancelled', $recipient, [
            'service' => $service,
            'from_name' => auth()->user()->name,
        ]);

        ActivityLog::record('service.transfer_cancelled', $service, ['to_user_id' => $transfer->to_user_id]);

        return back()->with('status', __('Transfer cancelled.'));
    }

    public function showTransferAccept(string $token)
    {
        $transfer = $this->findUsableTransfer($token);

        if (! $transfer) {
            return redirect()->route('dashboard')
                ->withErrors(['transfer' => __('This transfer link is invalid or has expired.')]);
        }

        abort_unless($this->transferAcceptableFor($transfer), 403);

        if (! auth()->user()->email_verified_at) {
            return redirect()->route('dashboard')
                ->withErrors(['transfer' => __('Verify your email before accepting a transfer.')]);
        }

        $transfer->load('service.product', 'fromUser');

        return view('services.transfer-accept', ['transfer' => $transfer]);
    }

    public function acceptTransfer(string $token, ProvisioningService $provisioning)
    {
        $transfer = $this->findUsableTransfer($token);

        if (! $transfer) {
            return redirect()->route('dashboard')
                ->withErrors(['transfer' => __('This transfer link is invalid or has expired.')]);
        }

        abort_unless($this->transferAcceptableFor($transfer), 403);

        if (! auth()->user()->email_verified_at) {
            return back()->withErrors(['transfer' => __('Verify your email before accepting a transfer.')]);
        }

        $service = $transfer->service()->firstOrFail();
        $fromUser = $transfer->fromUser;

        if (! $provisioning->transferOwnership($service, auth()->user())) {
            return back()->withErrors(['transfer' => __('Transfer failed on the panel. Please contact support.')]);
        }

        $transfer->update(['to_user_id' => auth()->id(), 'accepted_at' => now()]);

        ActivityLog::record('service.transferred', $service, [
            'from_user_id' => $fromUser->id,
            'to_user_id' => auth()->id(),
        ]);

        $notifications = app(NotificationService::class);
        $notifications->send('service.transfer_completed', auth()->user(), [
            'service' => $service->fresh(),
            'from_name' => $fromUser->name,
            'to_name' => auth()->user()->name,
        ]);
        $notifications->send('service.transfer_completed', $fromUser, [
            'service' => $service->fresh(),
            'from_name' => $fromUser->name,
            'to_name' => auth()->user()->name,
        ]);

        return redirect()->route('services.show', $service)
            ->with('status', __('Service transferred to you.'));
    }

    /** The logged-in user may accept when linked by account id or by offered email. */
    protected function transferAcceptableFor(ServiceTransfer $transfer): bool
    {
        $user = auth()->user();

        if (! $user) {
            return false;
        }

        return $transfer->to_user_id
            ? $transfer->to_user_id === $user->id
            : strtolower((string) $transfer->to_email) === strtolower($user->email);
    }

    protected function findUsableTransfer(string $token): ?ServiceTransfer
    {
        $transfer = ServiceTransfer::query()
            ->where('token_hash', hash('sha256', $token))
            ->with('service')
            ->first();

        return ($transfer && $transfer->isUsable()) ? $transfer : null;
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

    public function upgrade(Request $request, Service $service, BillingService $billing)
    {
        abort_unless($service->user_id === auth()->id(), 403);

        $data = $request->validate(['product_id' => ['required', 'exists:products,id']]);

        $newProduct = Product::with('prices')->where('active', true)->findOrFail($data['product_id']);

        abort_unless($newProduct->server_type === $service->server_type, 422, 'New plan must be the same server type.');
        abort_unless((int) ($newProduct->server_instance_id ?? 0) === (int) ($service->server_instance_id ?? 0), 422, 'New plan must be on the same server panel.');
        abort_unless($newProduct->priceFor($service->cycle), 422, 'New plan does not offer your billing cycle.');

        $invoice = $billing->createUpgradeInvoice($service, $newProduct);

        if ((float) $invoice->total <= 0) {
            $billing->markInvoicePaid($invoice, 'wallet', 'free-'.Str::random(10), ['settled' => 'zero_upgrade']);

            return redirect()->route('services.show', $service)->with('status', __('Upgraded.'));
        }

        // Wallet payment fulfills (and upgrades) immediately.
        if ($request->boolean('use_wallet') && $billing->payWithWallet($request->user(), $invoice)) {
            return redirect()->route('services.show', $service)->with('status', __('Upgraded.'));
        }

        $manager = app(GatewayManager::class);
        $first = $manager->enabledEntries()->first();
        $gateway = $first ? $manager->resolveSelection($first['key'], true) : null;
        abort_if(! $gateway, 422, 'No payment gateway available.');

        $invoice->update(['gateway_instance_id' => $gateway->instanceId()]);

        try {
            return redirect()->away($gateway->pay($invoice));
        } catch (HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('services.show', $service)
                ->withErrors(['gateway' => __('Payment could not be started. Please try again.')]);
        }
    }

    public function power(Request $request, Service $service)
    {
        abort_unless($service->allowsMember(auth()->user(), 'power'), 403);
        abort_unless($service->isActive(), 422, __('Service is not active.'));

        $data = $request->validate([
            'signal' => ['required', 'in:start,restart,stop,kill'],
        ]);

        try {
            $driver = app(ServerManager::class)->findForService($service, false);
            if ($driver && method_exists($driver, 'powerAction')) {
                $driver->powerAction($service, $data['signal']);
            } elseif ($service->server_type === 'pterodactyl' && ! $service->server_instance_id) {
                $identifier = $service->properties['ptero_identifier'] ?? null;
                abort_unless($identifier, 422, __('Server identifier not found.'));
                (new PterodactylClient)->power($identifier, $data['signal']);
            } else {
                abort(422, __('Power actions not supported for this service.'));
            }
        } catch (\Throwable $e) {
            Log::warning('Power action failed', ['service' => $service->id, 'signal' => $data['signal'], 'error' => $e->getMessage()]);

            $message = str_contains($e->getMessage(), 'Client API key')
                ? __('Power controls need the panel Client API key, which is not configured yet.')
                : __('The panel could not complete that action. Try again in a moment.');

            return back()->withErrors(['error' => $message]);
        }

        $signalMessages = [
            'start' => __('Server starting…'),
            'restart' => __('Server restarting…'),
            'stop' => __('Server stopping…'),
            'kill' => __('Server killed.'),
        ];

        return back()->with('status', $signalMessages[$data['signal']] ?? __('Power signal sent.'));
    }

    public function reinstall(Service $service)
    {
        abort_unless($service->allowsMember(auth()->user(), 'reinstall') && $service->ptero_server_id, 403);
        abort_unless($service->isActive(), 422, __('Service is not active.'));

        try {
            if ($service->server_instance_id) {
                $instance = ServerInstance::query()->find($service->server_instance_id);
                abort_unless($instance && $instance->extension === 'pterodactyl', 422, __('Server instance is no longer available.'));
                $settings = $instance->settings ?? [];
                $client = new PterodactylClient($settings['url'] ?? null, $settings['key'] ?? null, $settings['client_key'] ?? null);
            } else {
                $client = new PterodactylClient;
            }
            $client->reinstall((int) $service->ptero_server_id);
        } catch (HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::warning('Reinstall failed', ['service' => $service->id, 'error' => $e->getMessage()]);

            return back()->withErrors(['error' => __('The panel could not reinstall this server. Try again in a moment.')]);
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

        // Lock the service row so double-submits cannot create two
        // pending requests for the same service.
        $cancellation = DB::transaction(function () use ($service, $data) {
            Service::query()->whereKey($service->id)->lockForUpdate()->firstOrFail();

            $existing = CancellationRequest::query()
                ->where('service_id', $service->id)->where('status', 'pending')->first();

            abort_if($existing, 422, 'A cancellation request is already pending.');

            return CancellationRequest::query()->create([
                'service_id' => $service->id,
                'user_id' => auth()->id(),
                'reason' => $data['reason'],
                'note' => $data['note'] ?? null,
                'status' => 'pending',
            ]);
        });

        app(NotificationService::class)->send('cancellation.requested', $request->user(), [
            'service' => $service,
        ]);

        return redirect()->route('services.show', $service)
            ->with('status', __('Cancellation requested. We will confirm by email.'));
    }
}
