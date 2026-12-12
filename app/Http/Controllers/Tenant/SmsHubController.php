<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\SmsCampaign;
use App\Models\SmsLog;
use App\Models\SmsTemplate;
use App\Models\TenantSmsWallet;
use App\Services\Sms\MessagingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SmsHubController extends Controller
{
    public function __construct(
        protected MessagingService $messaging
    ) {}

    public function index(): View
    {
        if (!auth()->user()?->hasAnyPermission(['sms.send', 'sms.manage'])) {
            abort(403, 'Missing permission: sms.send or sms.manage');
        }

        $tenant = app('currentTenant');
        $wallet = TenantSmsWallet::forTenant($tenant);
        $templates = SmsTemplate::where('tenant_id', $tenant->id)->where('is_active', true)->orderBy('name')->get();
        $classes = SchoolClass::where('tenant_id', $tenant->id)->with('sections')->orderBy('numeric_order')->get();
        $sections = Section::where('tenant_id', $tenant->id)->with('schoolClass')->orderBy('name')->get();

        $monthLogs = SmsLog::where('tenant_id', $tenant->id)
            ->whereMonth('created_at', now()->month)
            ->whereYear('created_at', now()->year)
            ->get();

        $sentThisMonth = $monthLogs->whereIn('status', ['sent', 'delivered'])->count();
        $totalMonth = $monthLogs->count();
        $deliveryRate = $totalMonth > 0 ? round(($sentThisMonth / $totalMonth) * 100, 1) : 100.0;

        $campaigns = SmsCampaign::where('tenant_id', $tenant->id)
            ->with(['creator', 'template'])
            ->latest()
            ->limit(15)
            ->get();

        return view('tenant.communications.sms.index', compact(
            'tenant',
            'wallet',
            'templates',
            'classes',
            'sections',
            'sentThisMonth',
            'deliveryRate',
            'campaigns'
        ));
    }

    public function sendCampaign(Request $request): RedirectResponse
    {
        if (!auth()->user()?->hasPermission('sms.send')) {
            abort(403, 'Missing permission: sms.send');
        }

        $tenant = app('currentTenant');
        $validated = $request->validate([
            'channel' => ['required', 'in:sms,whatsapp'],
            'audience_type' => ['required', 'in:all_parents,specific_class,specific_section,fee_defaulters,all_staff,custom_numbers'],
            'sms_template_id' => ['nullable', Rule::exists('sms_templates', 'id')->where('tenant_id', $tenant->id)],
            'school_class_id' => ['nullable', Rule::exists('school_classes', 'id')->where('tenant_id', $tenant->id)],
            'section_id' => ['nullable', Rule::exists('sections', 'id')->where('tenant_id', $tenant->id)],
            'custom_numbers' => ['nullable', 'string', 'max:10000'],
            'message_body' => ['required', 'string', 'min:2', 'max:2000'],
        ]);

        try {
            $campaign = $this->messaging->sendCampaign($tenant, auth()->user(), [
                'channel' => $validated['channel'],
                'audience_type' => $validated['audience_type'],
                'sms_template_id' => $validated['sms_template_id'] ?? null,
                'message_body' => $validated['message_body'],
                'audience_filters' => [
                    'school_class_id' => $validated['school_class_id'] ?? null,
                    'section_id' => $validated['section_id'] ?? null,
                    'custom_numbers' => $validated['custom_numbers'] ?? null,
                ],
            ]);

            return back()->with('status', "Campaign queued/sent to {$campaign->total_recipients} recipient(s) ({$campaign->credits_deducted} credits used).");
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }
    }

    public function settings(): View
    {
        if (!auth()->user()?->hasPermission('sms.manage')) {
            abort(403, 'Missing permission: sms.manage');
        }

        $tenant = app('currentTenant');
        $wallet = TenantSmsWallet::forTenant($tenant);
        $templates = SmsTemplate::where('tenant_id', $tenant->id)->latest()->get();

        return view('tenant.communications.sms.settings', compact('tenant', 'wallet', 'templates'));
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        if (!auth()->user()?->hasPermission('sms.manage')) {
            abort(403, 'Missing permission: sms.manage');
        }

        $tenant = app('currentTenant');
        $wallet = TenantSmsWallet::forTenant($tenant);

        $validated = $request->validate([
            'sender_id' => ['nullable', 'string', 'max:11'],
            'dlt_entity_id' => ['nullable', 'string', 'max:100'],
            'active_provider' => ['required', 'in:log,twilio,msg91,custom_webhook'],
            'low_balance_threshold' => ['required', 'integer', 'min:0', 'max:100000'],
            'credentials' => ['nullable', 'array'],
        ]);

        $creds = $wallet->provider_credentials ?? [];
        if (!empty($validated['credentials'])) {
            foreach ($validated['credentials'] as $k => $v) {
                if ($v !== null && $v !== '') {
                    $creds[$k] = $v;
                }
            }
        }

        $wallet->update([
            'sender_id' => $validated['sender_id'] ?? null,
            'dlt_entity_id' => $validated['dlt_entity_id'] ?? null,
            'active_provider' => $validated['active_provider'],
            'low_balance_threshold' => $validated['low_balance_threshold'],
            'provider_credentials' => $creds,
        ]);

        return back()->with('status', 'SMS & WhatsApp gateway settings updated.');
    }

    public function storeTemplate(Request $request): RedirectResponse
    {
        if (!auth()->user()?->hasPermission('sms.manage')) {
            abort(403, 'Missing permission: sms.manage');
        }

        $tenant = app('currentTenant');
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'channel' => ['required', 'in:sms,whatsapp'],
            'category' => ['required', 'in:attendance,fee_reminder,fee_receipt,exam_result,emergency,general'],
            'dlt_template_id' => ['nullable', 'string', 'max:100'],
            'body' => ['required', 'string', 'max:2000'],
        ]);

        SmsTemplate::create([
            'tenant_id' => $tenant->id,
            'name' => $validated['name'],
            'channel' => $validated['channel'],
            'category' => $validated['category'],
            'dlt_template_id' => $validated['dlt_template_id'] ?? null,
            'body' => $validated['body'],
            'is_active' => true,
        ]);

        return back()->with('status', "Template '{$validated['name']}' created.");
    }

    public function destroyTemplate(SmsTemplate $template): RedirectResponse
    {
        if (!auth()->user()?->hasPermission('sms.manage')) {
            abort(403, 'Missing permission: sms.manage');
        }

        $tenant = app('currentTenant');
        if (!$tenant || $template->tenant_id !== $tenant->id) {
            abort(404);
        }

        $template->delete();
        return back()->with('status', 'Template deleted.');
    }

    public function logs(Request $request): View
    {
        if (!auth()->user()?->hasAnyPermission(['sms.send', 'sms.manage'])) {
            abort(403, 'Missing permission: sms.send or sms.manage');
        }

        $tenant = app('currentTenant');
        $query = SmsLog::where('tenant_id', $tenant->id)->with('campaign')->latest();

        if ($request->filled('phone')) {
            $query->where('recipient_phone', 'like', '%' . trim((string) $request->query('phone')) . '%');
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('sms_campaign_id')) {
            $query->where('sms_campaign_id', $request->query('sms_campaign_id'));
        }

        $logs = $query->paginate(25)->withQueryString();
        $campaigns = SmsCampaign::where('tenant_id', $tenant->id)->latest()->get();

        return view('tenant.communications.sms.logs', compact('tenant', 'logs', 'campaigns'));
    }
}
