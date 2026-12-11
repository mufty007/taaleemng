<?php

namespace App\Http\Controllers\Platform;

use App\Enums\MessageChannel;
use App\Enums\MessageStatus;
use App\Http\Controllers\Controller;
use App\Mail\SmtpTestMail;
use App\Models\User;
use App\Support\Messaging\Sms\Sms;
use App\Support\Money;
use App\Support\Payments\Paystack;
use App\Support\Platform\PlatformSettings;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Platform-wide settings for the super admin: the Paystack account schools collect
 * fees through, the one SMTP account every school's email goes out from, the SMS
 * account, and the company details the public website shows.
 */
class SettingsController extends Controller
{
    public function edit(Request $request): View
    {
        $secret = (string) config('services.paystack.secret_key');

        return view('platform.settings', [
            'paystack' => [
                'source' => PlatformSettings::source('paystack_secret_key'),
                'mode' => match (true) {
                    str_starts_with($secret, 'sk_live_') => 'live',
                    str_starts_with($secret, 'sk_test_') => 'test',
                    default => null,
                },
                'publicKey' => PlatformSettings::get('paystack_public_key') ?? config('services.paystack.public_key'),
                'secretMask' => PlatformSettings::mask($secret),
                'requiresSubaccount' => app(Paystack::class)->requiresSubaccount(),
            ],
            'mail' => [
                'source' => PlatformSettings::source('mail_host'),
                'host' => PlatformSettings::get('mail_host'),
                'port' => PlatformSettings::get('mail_port') ?? '587',
                'encryption' => PlatformSettings::get('mail_encryption') ?? 'tls',
                'username' => PlatformSettings::get('mail_username'),
                'passwordMask' => PlatformSettings::mask(PlatformSettings::get('mail_password')),
                'fromAddress' => PlatformSettings::get('mail_from_address') ?? config('mail.from.address'),
                'fromName' => PlatformSettings::get('mail_from_name') ?? config('mail.from.name'),
                'mailer' => config('mail.default'),
            ],
            'sms' => [
                'source' => PlatformSettings::source('sms_provider'),
                'provider' => config('services.sms.provider'),
                'keyMask' => PlatformSettings::mask((string) config('services.sms.api_key')),
                'senderId' => config('services.sms.sender_id'),
                'username' => config('services.sms.username'),
                'ready' => Sms::configured(),
                'providers' => Sms::PROVIDERS,
                // Across every school this month: messages and SMS pages.
                'thisMonth' => DB::table('message_logs')
                    ->where('channel', MessageChannel::Sms->value)
                    ->where('status', MessageStatus::Sent->value)
                    ->where('created_at', '>=', now()->startOfMonth())
                    ->selectRaw('count(*) as messages, coalesce(sum(units), 0) as pages')
                    ->first(),
            ],
            'company' => [
                'name' => config('taaleem.marketing.company_name'),
                'rcNumber' => config('taaleem.marketing.rc_number'),
                'address' => config('taaleem.marketing.address'),
                'email' => config('taaleem.marketing.contact_email'),
                'phone' => User::displayPhone(config('taaleem.marketing.phone')),
                'whatsapp' => User::displayPhone(config('taaleem.marketing.whatsapp_number')),
                'socials' => (array) config('taaleem.marketing.socials'),
                'bank' => (array) config('taaleem.marketing.bank'),
            ],
            'webhookUrl' => route('webhooks.paystack'),
            'testRecipient' => $request->user()->email,
        ]);
    }

    public function updatePaystack(Request $request): RedirectResponse
    {
        if ($request->boolean('forget')) {
            PlatformSettings::put(['paystack_public_key' => null, 'paystack_secret_key' => null]);
            activity('platform')->log('removed the saved Paystack keys');

            return redirect()->to(route('platform.settings.edit').'#paystack')->with('status', 'Saved Paystack keys removed. The server’s .env keys apply again, if it has any.');
        }

        $data = $request->validateWithBag('paystack', [
            'public_key' => ['required', 'string', 'max:120', 'regex:/^pk_(test|live)_[A-Za-z0-9]+$/'],
            'secret_key' => [Rule::requiredIf(blank(PlatformSettings::get('paystack_secret_key'))), 'nullable', 'string', 'max:120', 'regex:/^sk_(test|live)_[A-Za-z0-9]+$/'],
        ], [
            'public_key.regex' => 'A Paystack public key starts with pk_test_ or pk_live_.',
            'secret_key.regex' => 'A Paystack secret key starts with sk_test_ or sk_live_.',
            'secret_key.required' => 'Enter the secret key from Paystack: Settings > API Keys & Webhooks.',
        ]);

        $secret = $data['secret_key'] ?? PlatformSettings::get('paystack_secret_key');

        if (Str::contains($data['public_key'], '_live_') !== Str::contains((string) $secret, '_live_')) {
            return back()->withInput()->withErrors(['public_key' => 'Use the test pair or the live pair of keys, not one of each.'], 'paystack');
        }

        PlatformSettings::put(['paystack_public_key' => $data['public_key'], 'paystack_secret_key' => $secret]);
        activity('platform')->log('updated the Paystack keys ('.(Str::contains((string) $secret, '_live_') ? 'live' : 'test').' mode)');

        return redirect()->to(route('platform.settings.edit').'#paystack')->with('status', 'Paystack keys saved. Use “Check connection” to confirm Paystack accepts them.');
    }

    /**
     * Ask Paystack for the account balance: proves the secret key works.
     */
    public function testPaystack(Paystack $paystack): RedirectResponse
    {
        if (! $paystack->isConfigured()) {
            return back()->with('status', 'Add the Paystack keys first.');
        }

        try {
            $balances = $paystack->balance();
        } catch (Throwable) {
            return back()->with('status', 'Paystack did not accept the secret key, or could not be reached. Check the key and the server’s internet connection.');
        }

        $naira = collect($balances)->firstWhere('currency', 'NGN');

        return back()->with('status', 'Connected to Paystack. Balance: '.Money::format((int) ($naira['balance'] ?? 0)).'.');
    }

    public function updateMail(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('mail', [
            'host' => ['required', 'string', 'max:190'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'encryption' => ['required', Rule::in(['tls', 'ssl'])],
            'username' => ['nullable', 'string', 'max:190'],
            'password' => ['nullable', 'string', 'max:190'],
            'from_address' => ['required', 'email', 'max:190'],
            'from_name' => ['required', 'string', 'max:100'],
        ]);

        PlatformSettings::put([
            'mail_host' => trim($data['host']),
            'mail_port' => (string) $data['port'],
            'mail_encryption' => $data['encryption'],
            'mail_username' => $data['username'] ?? null,
            'mail_password' => filled($data['password'] ?? null) ? $data['password'] : PlatformSettings::get('mail_password'),
            'mail_from_address' => Str::lower($data['from_address']),
            'mail_from_name' => $data['from_name'],
        ]);

        // Queue workers read mail settings when they start; restart them so queued email uses the new account.
        Artisan::call('queue:restart');
        activity('platform')->log('updated the email (SMTP) settings');

        return redirect()->to(route('platform.settings.edit').'#email')->with('status', 'Email settings saved. Send a test email to check them.');
    }

    public function testMail(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('mailTest', ['to' => ['required', 'email', 'max:190']]);

        try {
            Mail::to($data['to'])->send(new SmtpTestMail($request->user()->name));
        } catch (Throwable $exception) {
            return back()->withInput()->with('status', 'The email could not be sent: '.Str::limit($exception->getMessage(), 180));
        }

        return back()->with('status', "Test email sent to {$data['to']}. If it doesn’t arrive in a few minutes, check the spam folder and the SMTP details.");
    }

    public function updateSms(Request $request): RedirectResponse
    {
        if ($request->boolean('clear')) {
            PlatformSettings::put(array_fill_keys(PlatformSettings::SMS, null));
            activity('platform')->log('cleared the SMS settings');

            return redirect()->to(route('platform.settings.edit').'#sms')->with('status', 'SMS settings cleared. The server’s .env applies again.');
        }

        $data = $request->validateWithBag('sms', [
            'provider' => ['required', Rule::in(array_keys(Sms::PROVIDERS))],
            'api_key' => [Rule::requiredIf(fn () => $request->input('provider') !== 'log' && blank(PlatformSettings::get('sms_api_key'))), 'nullable', 'string', 'max:190'],
            'sender_id' => [Rule::requiredIf(fn () => $request->input('provider') === 'termii'), 'nullable', 'string', 'max:11', 'regex:/^[A-Za-z0-9 ]+$/'],
            'username' => [Rule::requiredIf(fn () => $request->input('provider') === 'africastalking'), 'nullable', 'string', 'max:100'],
        ], [
            'api_key.required' => 'Enter the API key from the provider’s dashboard.',
            'sender_id.required' => 'Termii needs the sender ID it approved for you.',
            'sender_id.max' => 'A sender ID is at most 11 letters or numbers.',
            'sender_id.regex' => 'A sender ID is letters, numbers and spaces only.',
            'username.required' => 'Africa’s Talking needs your account username.',
        ]);

        PlatformSettings::put([
            'sms_provider' => $data['provider'],
            'sms_api_key' => filled($data['api_key'] ?? null) ? trim((string) $data['api_key']) : PlatformSettings::get('sms_api_key'),
            'sms_sender_id' => filled($data['sender_id'] ?? null) ? trim((string) $data['sender_id']) : null,
            'sms_username' => filled($data['username'] ?? null) ? trim((string) $data['username']) : null,
        ]);
        Artisan::call('queue:restart');
        activity('platform')->log('updated the SMS settings ('.Sms::PROVIDERS[$data['provider']].')');

        return redirect()->to(route('platform.settings.edit').'#sms')->with('status', 'SMS settings saved. Send a test message to check them.');
    }

    /**
     * The company name, RC number, address, phone, WhatsApp and social links in the
     * website's footer, on the contact page and in the legal pages, and the bank account
     * schools pay Ta'aleem invoices into by transfer. A blank field falls back to the server's .env.
     */
    public function updateCompany(Request $request): RedirectResponse
    {
        $nigerianPhone = function (string $attribute, mixed $value, Closure $fail): void {
            if (filled($value) && User::normalisePhone((string) $value) === null) {
                $fail('Enter a Nigerian phone number, e.g. 0803 123 4567.');
            }
        };

        $data = $request->validateWithBag('company', [
            'company_name' => ['nullable', 'string', 'max:120'],
            'company_rc_number' => ['nullable', 'string', 'max:30'],
            'company_address' => ['nullable', 'string', 'max:300'],
            'contact_email' => ['required', 'email', 'max:190'],
            'contact_phone' => ['nullable', 'string', 'max:20', $nigerianPhone],
            'contact_whatsapp' => ['nullable', 'string', 'max:20', $nigerianPhone],
            'bank_name' => ['nullable', 'string', 'max:80'],
            'bank_account_number' => ['nullable', 'string', 'regex:/^\d{10}$/'],
            'bank_account_name' => ['nullable', 'string', 'max:120'],
            'social_facebook' => ['nullable', 'url:https', 'max:190'],
            'social_instagram' => ['nullable', 'url:https', 'max:190'],
            'social_x' => ['nullable', 'url:https', 'max:190'],
            'social_linkedin' => ['nullable', 'url:https', 'max:190'],
        ], [
            'url' => 'Paste the full link, starting with https://',
            'bank_account_number.regex' => 'Enter the 10-digit NUBAN account number.',
        ]);

        $values = [];

        foreach (array_keys(PlatformSettings::COMPANY) as $key) {
            $value = filled($data[$key] ?? null) ? trim((string) $data[$key]) : null;

            $values[$key] = match (true) {
                $value === null => null,
                in_array($key, ['contact_phone', 'contact_whatsapp'], true) => User::normalisePhone($value),
                $key === 'contact_email' => Str::lower($value),
                default => $value,
            };
        }

        PlatformSettings::put($values);
        activity('platform')->log('updated the company and contact details');

        return redirect()->to(route('platform.settings.edit').'#company')->with('status', 'Company details saved. The website shows them straight away.');
    }

    public function testSms(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('smsTest', ['to' => ['required', 'string', 'max:20']]);
        $number = Sms::number($data['to']);
        $gateway = Sms::gateway();

        if ($number === null) {
            return back()->withInput()->withErrors(['to' => 'Enter a Nigerian mobile number, e.g. 0803 123 4567.'], 'smsTest');
        }

        if ($gateway === null) {
            return back()->with('status', 'SMS is not set up yet. Save the provider’s details first.');
        }

        $result = $gateway->send($number, config('app.name').': this is a test message from the platform console. SMS to parents is working.');

        return redirect()->to(route('platform.settings.edit').'#sms')->with('status', $result->sent
            ? "Test SMS sent to {$data['to']}."
            : 'The SMS was not sent. '.$result->error);
    }
}
