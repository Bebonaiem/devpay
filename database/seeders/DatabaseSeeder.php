<?php

namespace Database\Seeders;

use App\Models\Currency;
use App\Models\Faq;
use App\Models\Setting;
use App\Models\Testimonial;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['admin', 'support', 'accountant', 'client'] as $role) {
            Role::findOrCreate($role);
        }

        foreach ([
            'site.name' => 'Devliopay',
            'site.currency' => config('devliopay.base_currency', 'USD'),
            'theme.active' => 'default',
            'referral.percent' => (string) config('devliopay.referral_percent', 10),
            'notify.mail_enabled' => '1',
        ] as $key => $value) {
            Setting::query()->firstOrCreate(['key' => $key], ['value' => $value]);
        }

        // Preset currencies (rate = units per 1 unit of base currency).
        // Prices are defined in base; invoices freeze in the customer's
        // currency at creation. Rates can be adjusted later in Settings.
        // Only USD + EUR + EGP are offered — anything else is removed below
        // so stale installs converge to the same three.
        $presets = [
            ['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$', 'rate' => 1, 'is_default' => true],
            ['code' => 'EUR', 'name' => 'Euro', 'symbol' => '€', 'rate' => 0.92],
            ['code' => 'EGP', 'name' => 'Egyptian Pound', 'symbol' => 'E£', 'rate' => 48],
        ];

        foreach ($presets as $preset) {
            Currency::query()->updateOrCreate(
                ['code' => $preset['code']],
                [...$preset, 'active' => true]
            );
        }

        Currency::query()->whereNotIn('code', ['USD', 'EUR', 'EGP'])->delete();

        // Flag the admin's default display currency (USD on fresh installs).
        $defaultDisplay = strtoupper((string) Setting::get('site.currency', 'USD'));

        if (! in_array($defaultDisplay, ['USD', 'EUR', 'EGP'], true)) {
            $defaultDisplay = 'USD';
            Setting::set('site.currency', 'USD');
        }

        Currency::query()->update(['is_default' => false]);
        Currency::query()->where('code', $defaultDisplay)->update(['is_default' => true]);

        $email = env('ADMIN_EMAIL', 'admin@devliopay.test');

        // The documented dev default password must never silently ship
        // to production: seeding there requires an explicit secret.
        $adminPassword = env('ADMIN_PASSWORD', 'password');
        if (app()->environment('production') && ($adminPassword === '' || $adminPassword === 'password')) {
            throw new \RuntimeException('Refusing to seed the default admin password in production. Set a strong ADMIN_PASSWORD in .env first.');
        }

        $admin = User::query()->firstOrCreate(['email' => $email], [
            'name' => 'Admin',
            'password' => $adminPassword,
            'lang' => 'ar',
            'referral_code' => strtoupper(Str::random(8)),
        ]);

        if (! $admin->email_verified_at) {
            $admin->forceFill(['email_verified_at' => now()])->save();
        }

        $admin->assignRole('admin');

        // Starter content so the homepage never looks empty.
        $faqs = [
            ['How fast is setup?', 'ما سرعة التجهيز؟', 'Payment confirmed → server created automatically, usually under two minutes.', 'تأكيد الدفع ← إنشاء السيرفر تلقائيًا، عادة في أقل من دقيقتين.'],
            ['What happens if I miss a payment?', 'ماذا يحدث إذا فاتني الدفع؟', 'You get reminders, then a short suspension — your files stay put through the grace period.', 'ستصلك تذكيرات، ثم إيقاف قصير — وتبقى ملفاتك محفوظة خلال فترة السماح.'],
            ['Can I upgrade later?', 'هل يمكنني الترقية لاحقًا؟', 'Yes — pay only the prorated difference, resources change without reinstall.', 'نعم — ادفع فقط فرق السعر المتناسب، وتتغير الموارد بدون إعادة تثبيت.'],
        ];

        foreach ($faqs as $i => [$qEn, $qAr, $aEn, $aAr]) {
            Faq::query()->firstOrCreate(
                ['question->en' => $qEn],
                [
                    'question' => ['en' => $qEn, 'ar' => $qAr],
                    'answer' => ['en' => $aEn, 'ar' => $aAr],
                    'active' => true,
                    'sort' => $i,
                ]
            );
        }

        // Wall of love: local portraits (public/images/testimonials) + bilingual quotes.
        $faces = '/images/testimonials';
        $ext = '.jpg';
        $wall = [
            ['Karim G.', "{$faces}/men-32{$ext}", 5, 'Moved three servers over in one evening. Zero downtime, instant setup.', 'نقلت 3 سيرفرات في أمسية واحدة. بدون توقف، وتجهيز فوري.'],
            ['Omar S.', "{$faces}/men-45{$ext}", 5, 'Cheapest 8GB plan I could find, and the panel is actually fast.', 'أرخص باقة 8 جيجا لقيتها، واللوحة سريعة فعلاً.'],
            ['Layla H.', "{$faces}/women-44{$ext}", 5, 'My Minecraft server was online before my coffee got cold.', 'سيرفر الماين كرافت اشتغل قبل ما القهوة تبرد.'],
            ['Youssef R.', "{$faces}/men-22{$ext}", 4, 'Support answered at 3am and fixed my modpack issue in minutes.', 'الدعم رد الساعة 3 الفجر وحل مشكلة المودباك في دقايق.'],
            ['Mariam K.', "{$faces}/women-68{$ext}", 5, 'Upgraded from 4GB to 16GB without losing a single file.', 'رقيت من 4 جيجا لـ 16 من غير ما أخسر أي ملف.'],
            ['Ahmed F.', "{$faces}/men-75{$ext}", 5, 'Wallet top-up makes renewals one click. Renewed for a whole year.', 'شحن المحفظة بيخلي التجديد بضغطة واحدة. جددت سنة كاملة.'],
            ['Sara M.', "{$faces}/women-12{$ext}", 5, 'The status page is honest — they warned us before maintenance.', 'صفحة الحالة صادقة — نبهونا قبل الصيانة.'],
            ['Mostafa A.', "{$faces}/men-53{$ext}", 4, 'Rust server with 50 players, zero lag spikes all wipe.', 'سيرفر راست عليه 50 لاعب، من غير لاج طول الوايب.'],
            ['Nour E.', "{$faces}/women-33{$ext}", 5, 'Coupons actually work. Got 20% off my first three months.', 'الكوبونات شغالة بجد. خدت خصم 20% على أول 3 شهور.'],
            ['Khaled T.', "{$faces}/men-41{$ext}", 5, 'FiveM server setup in two minutes flat. My community loves it.', 'سيرفر الفايف إم اتعمل في دقيقتين بالظبط. الكوميونيتي مبسوط.'],
            ['Jana W.', "{$faces}/women-56{$ext}", 5, 'Moved my ARK cluster over — backups made it painless.', 'نقلت كلاستر الأرك — النسخ الاحتياطي سهل كل حاجة.'],
            ['Hassan B.', "{$faces}/men-64{$ext}", 4, 'Good prices, great panel. Wish there were more locations.', 'أسعار كويسة ولوحة ممتازة. ياريت يزودوا أماكن أكتر.'],
        ];

        foreach ($wall as $i => [$name, $avatar, $rating, $en, $ar]) {
            Testimonial::query()->updateOrCreate(
                ['name' => $name],
                [
                    'avatar' => $avatar,
                    'text' => ['en' => $en, 'ar' => $ar],
                    'rating' => $rating,
                    'active' => true,
                    'sort' => $i,
                ]
            );
        }
    }
}
