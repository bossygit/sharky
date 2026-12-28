<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\Variant;
use App\Modules\Commerce\Application\CartService;
use App\Modules\Commerce\Application\CheckoutService;
use App\Modules\Commerce\Application\NewOrderNotifier;
use App\Modules\Commerce\Domain\Models\CommerceSetting;
use App\Modules\Commerce\Domain\Models\Order;
use App\Modules\Commerce\Mail\NewOrderMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/** La boutique reçoit un e-mail à chaque commande enregistrée. */
class NewOrderEmailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['commerce.whatsapp.enabled' => true, 'commerce.whatsapp.number' => '242069937491']);
    }

    public function test_whatsapp_order_emails_the_admin_accounts_by_default(): void
    {
        Mail::fake();
        $admin = $this->user('admin');
        $this->user('customer');

        $this->post(route('whatsapp.order.product'), ['variant_id' => $this->variant()->id, 'quantity' => 2])->assertRedirect();

        $order = Order::query()->sole();
        Mail::assertSent(NewOrderMail::class, 1);
        Mail::assertSent(NewOrderMail::class, function (NewOrderMail $mail) use ($admin, $order) {
            $mail->assertHasSubject('Nouvelle commande '.$order->order_number.' : 8 800 XAF');
            $mail->assertSeeInText("Crème d'argan × 2 = 7 800 XAF");
            $mail->assertSeeInText('le client doit encore vous envoyer le message');
            $mail->assertSeeInText('/admin/orders/'.$order->id);

            return $mail->hasTo($admin->email);
        });
    }

    public function test_site_order_emails_the_chosen_addresses_with_the_customer_details(): void
    {
        Mail::fake();
        $this->user('admin');
        CommerceSetting::setValue(NewOrderNotifier::SETTING_KEY, ['a@test.cg', 'b@test.cg']);
        app(CartService::class)->add($this->variant()->id, 1);

        app(CheckoutService::class)->placeOrder(null, [
            'customer_name' => 'Jeanne N\'Goma',
            'customer_email' => 'jeanne@test.cg',
            'customer_phone' => '066000000',
            'delivery_address_text' => 'Bacongo, rue 12',
            'payment_method' => 'cash_on_delivery',
        ]);
        app(DeferredCallbackCollection::class)->invoke();

        Mail::assertSent(NewOrderMail::class, 2);
        foreach (['a@test.cg', 'b@test.cg'] as $email) {
            Mail::assertSent(NewOrderMail::class, function (NewOrderMail $mail) use ($email) {
                $mail->assertSeeInText("Jeanne N'Goma");
                $mail->assertSeeInText('066000000');
                $mail->assertSeeInText('Bacongo, rue 12');

                return $mail->hasTo($email);
            });
        }
    }

    public function test_a_mail_failure_never_blocks_the_order(): void
    {
        $this->user('admin');
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);

        $this->post(route('whatsapp.order.product'), ['variant_id' => $this->variant()->id])
            ->assertRedirect(route('order.show', Order::query()->sole()->uuid));
    }

    public function test_admin_chooses_the_recipients(): void
    {
        $admin = $this->user('admin');
        $url = route('admin.commerce.settings.update');

        $this->actingAs($admin)->put($url, ['shipping_fee_minor' => 1000, 'order_notification_emails' => 'A@test.cg, b@test.cg'])
            ->assertSessionHasNoErrors();
        $this->assertSame(['a@test.cg', 'b@test.cg'], app(NewOrderNotifier::class)->recipients());
        $this->actingAs($admin)->get(route('admin.commerce.settings'))->assertOk()->assertSee('value="a@test.cg, b@test.cg"', false);

        $this->actingAs($admin)->put($url, ['shipping_fee_minor' => 1000, 'order_notification_emails' => 'pas-une-adresse'])
            ->assertSessionHasErrors('order_notification_emails');
        $this->assertSame(['a@test.cg', 'b@test.cg'], app(NewOrderNotifier::class)->recipients());

        $this->actingAs($admin)->put($url, ['shipping_fee_minor' => 1000, 'order_notification_emails' => ''])->assertSessionHasNoErrors();
        $this->assertSame([$admin->email], app(NewOrderNotifier::class)->recipients());
    }

    public function test_a_role_without_customer_data_cannot_redirect_the_emails(): void
    {
        $sales = $this->user('sales-manager');

        $this->actingAs($sales)->get(route('admin.commerce.settings'))->assertOk()->assertDontSee('order_notification_emails');
        $this->actingAs($sales)->put(route('admin.commerce.settings.update'), ['shipping_fee_minor' => 1000, 'order_notification_emails' => 'x@test.cg'])
            ->assertForbidden();
        $this->actingAs($sales)->post(route('admin.commerce.settings.test-email'))->assertForbidden();
        $this->assertNull(CommerceSetting::getValue(NewOrderNotifier::SETTING_KEY));
    }

    public function test_test_email_reports_success_and_missing_or_broken_configuration(): void
    {
        $admin = $this->user('admin');
        $url = route('admin.commerce.settings.test-email');

        config(['mail.default' => 'log']);
        $this->actingAs($admin)->post($url)->assertSessionHas('error');

        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
        $this->actingAs($admin)->post($url)->assertSessionHas('error');

        config(['mail.default' => 'essai', 'mail.mailers.essai' => ['transport' => 'array']]);
        $this->actingAs($admin)->post($url)->assertSessionHas('success');
        $this->assertCount(1, app('mailer')->getSymfonyTransport()->messages());
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();

        return $user;
    }

    private function variant(): Variant
    {
        $product = Product::create([
            'uuid' => (string) Str::uuid(),
            'origin' => 'backoffice',
            'canonical_path' => '/produits/creme',
            'slug' => 'creme',
            'title' => "Crème d'argan",
            'status' => 'published',
            'published_at' => now(),
        ]);

        return Variant::create([
            'product_id' => $product->id,
            'sku' => 'SKU-CREME',
            'price_minor' => 3900,
            'currency_code' => 'XAF',
            'is_default' => true,
            'status' => 'active',
            'stock' => 50,
        ]);
    }
}
