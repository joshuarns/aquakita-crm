<?php

namespace Tests\Feature;

use App\Mail\LeadConfirmationMail;
use App\Mail\LeadReceivedMail;
use App\Models\Company;
use App\Models\FormView;
use App\Models\Lead;
use App\Models\LeadForm;
use App\Models\Source;
use App\Models\Status;
use App\Models\User;
use App\Support\LeadNotifier;
use App\Support\Tenancy;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class LeadFormPublicTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Status::create([
            'order' => 1,
            'name' => 'Nuevo',
            'description' => 'Estatus inicial',
            'is_final' => false,
            'is_won' => false,
            'active' => true,
        ]);
    }

    private function freshNonce(): string
    {
        return Crypt::encryptString((string) now()->timestamp);
    }

    public function test_public_form_page_renders(): void
    {
        $form = LeadForm::factory()->create(['name' => 'Contacto web']);

        $this->get(route('public.forms.show', $form->token))
            ->assertOk()
            ->assertSee('Nombre')
            ->assertSee('Enviar');
    }

    public function test_custom_submit_label_overrides_default(): void
    {
        $form = LeadForm::factory()->create(['submit_label' => 'Quiero información']);

        $this->get(route('public.forms.show', $form->token))
            ->assertOk()
            ->assertSee('Quiero información')
            ->assertDontSee('>Enviar<', escape: false);
    }

    public function test_form_page_no_longer_loads_its_own_google_tag(): void
    {
        $form = LeadForm::factory()->create(['analytics_id' => 'G-OLDTAG123']);

        $this->get(route('public.forms.show', $form->token))
            ->assertOk()
            ->assertDontSee('googletagmanager.com', escape: false)
            ->assertDontSee('G-OLDTAG123');
    }

    public function test_inactive_form_returns_404(): void
    {
        $form = LeadForm::factory()->inactive()->create();

        $this->get(route('public.forms.show', $form->token))->assertNotFound();
    }

    public function test_valid_submission_creates_lead(): void
    {
        $source = Source::create(['name' => 'Sitio web']);
        $form = LeadForm::factory()->create(['source_id' => $source->id]);

        $response = $this->post(route('public.forms.submit', $form->token), [
            '_nonce' => $this->freshNonce(),
            'first_name' => 'Ana',
            'last_name' => 'García',
            'email' => 'ana@example.com',
            'phone' => '5551234567',
            'description' => 'Quiero cotizar una alberca.',
        ]);

        $response->assertOk()->assertSee('¡Gracias!');

        $lead = Lead::first();
        $this->assertNotNull($lead);
        $this->assertSame('Ana', $lead->first_name);
        $this->assertSame($source->id, $lead->source_id);
        $this->assertSame($form->id, $lead->lead_form_id);
        $this->assertNull($lead->captured_by);
        $this->assertSame(1, $form->fresh()->submissions_count);
        $this->assertDatabaseHas('timeline_events', ['lead_id' => $lead->id, 'type' => 'captured']);
    }

    public function test_submission_stores_origin_page_url(): void
    {
        $form = LeadForm::factory()->create();

        $this->post(route('public.forms.submit', $form->token), [
            '_nonce' => $this->freshNonce(),
            'page_url' => 'https://cliente.com/landing/promo?utm=ads',
            'first_name' => 'Ana',
            'email' => 'ana@example.com',
        ])->assertOk();

        $this->assertSame('https://cliente.com/landing/promo?utm=ads', Lead::first()->landing);
    }

    public function test_submission_rejects_non_url_page_value(): void
    {
        $form = LeadForm::factory()->create();

        $this->post(route('public.forms.submit', $form->token), [
            '_nonce' => $this->freshNonce(),
            'page_url' => 'javascript:alert(1)',
            'first_name' => 'Ana',
            'email' => 'ana@example.com',
        ])->assertOk();

        $this->assertNull(Lead::first()->landing);
    }

    public function test_new_web_lead_notifies_admins_and_supervisors(): void
    {
        Mail::fake();
        $this->seed(RolePermissionSeeder::class);

        $admin = User::factory()->create(['active' => true]);
        $admin->assignRole('administrador');
        $vendedor = User::factory()->create(['active' => true]);
        $vendedor->assignRole('vendedor');

        $form = LeadForm::factory()->create();

        $this->post(route('public.forms.submit', $form->token), [
            '_nonce' => $this->freshNonce(),
            'first_name' => 'Ana',
            'email' => 'ana@example.com',
        ])->assertOk();

        $lead = Lead::first();

        // El administrador recibe campanita + correo; el vendedor NO (no ve la bandeja general).
        $this->assertDatabaseHas('lead_notifications', [
            'lead_id' => $lead->id, 'vendor_id' => $admin->id, 'type' => 'lead_recibido',
        ]);
        $this->assertDatabaseMissing('lead_notifications', ['vendor_id' => $vendedor->id]);
        Mail::assertSent(LeadReceivedMail::class, fn ($mail) => $mail->hasTo($admin->email));
    }

    public function test_widget_script_is_served(): void
    {
        $widget = LeadForm::factory()->create(['display_mode' => 'floating', 'launcher_label' => '¿Hablamos?']);

        $this->get(route('public.forms.widget', $widget->token))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/javascript; charset=utf-8')
            ->assertSee($widget->token)
            ->assertSee('if (e.data.whatsapp) { aqwWhatsapp(); }', escape: false)
            ->assertSee('window.gtag_report_conversion();', escape: false);
    }

    public function test_embed_script_reports_whatsapp_conversion_on_host_page(): void
    {
        $form = LeadForm::factory()->create();

        $this->get(route('public.forms.script', $form->token))
            ->assertOk()
            ->assertSee('aqwWhatsapp();', escape: false)
            ->assertSee('window.gtag_report_conversion();', escape: false);
    }

    public function test_whatsapp_handoff_link_shown_on_success(): void
    {
        $widget = LeadForm::factory()->create([
            'display_mode' => 'floating',
            'whatsapp_number' => '+52 55 1234 5678',
        ]);

        $this->post(route('public.forms.submit', $widget->token), [
            '_nonce' => $this->freshNonce(),
            'first_name' => 'Ana',
            'email' => 'ana@example.com',
        ])
            ->assertOk()
            ->assertSee('Continuar por WhatsApp')
            ->assertSee('https://wa.me/525512345678', escape: false)
            ->assertSee('onclick="aqWhatsappClick(this.href)"', escape: false)
            ->assertSee("whatsapp: url }, '*')", escape: false);
    }

    public function test_whatsapp_button_with_custom_label_on_embedded_form(): void
    {
        $form = LeadForm::factory()->create([
            'whatsapp_number' => '+52 55 1234 5678',
            'whatsapp_label' => 'Enviar mis datos por WhatsApp',
        ]);

        $this->post(route('public.forms.submit', $form->token), [
            '_nonce' => $this->freshNonce(),
            'first_name' => 'Ana',
            'email' => 'ana@example.com',
        ])
            ->assertOk()
            ->assertSee('Enviar mis datos por WhatsApp')
            ->assertSee('https://wa.me/525512345678', escape: false);
    }

    public function test_whatsapp_handoff_message_includes_origin_site_and_prompt(): void
    {
        $form = LeadForm::factory()->create([
            'whatsapp_number' => '+52 55 1234 5678',
        ]);

        $this->post(route('public.forms.submit', $form->token), [
            '_nonce' => $this->freshNonce(),
            'first_name' => 'Ana',
            'email' => 'ana@example.com',
            'page_url' => 'https://www.aquakita.com/landing/promo',
        ])
            ->assertOk()
            // El host de la landing (sin www.) va en el mensaje prellenado…
            ->assertSee('Estoy%20visitando%20la%20p%C3%A1gina%20aquakita.com', escape: false)
            // …y el mensaje cierra invitando a escribir.
            ->assertSee('Escriba%20su%20mensaje', escape: false);
    }

    public function test_no_whatsapp_link_without_number(): void
    {
        $form = LeadForm::factory()->create(['whatsapp_number' => null]);

        $this->post(route('public.forms.submit', $form->token), [
            '_nonce' => $this->freshNonce(),
            'first_name' => 'Ana',
            'email' => 'ana@example.com',
        ])
            ->assertOk()
            ->assertDontSee('wa.me');
    }

    public function test_free_text_catalog_fields_resolve_to_ids(): void
    {
        $form = LeadForm::factory()->create([
            'fields' => [
                ['key' => 'first_name', 'enabled' => true, 'required' => true, 'label' => 'Nombre'],
                ['key' => 'project_type_id', 'enabled' => true, 'required' => false, 'label' => 'Tipo de proyecto'],
                ['key' => 'country_id', 'enabled' => true, 'required' => false, 'label' => 'País'],
            ],
        ]);

        $this->post(route('public.forms.submit', $form->token), [
            '_nonce' => $this->freshNonce(),
            'first_name' => 'Ana',
            'project_type_id' => 'Riego industrial',
            'country_id' => 'Guatemala',
        ])->assertOk();

        $lead = Lead::first();
        $this->assertSame('Riego industrial', $lead->projectType->name);
        $this->assertSame('Guatemala', $lead->country->name);
    }

    public function test_client_receives_confirmation_email(): void
    {
        Mail::fake();
        $form = LeadForm::factory()->create();

        $this->post(route('public.forms.submit', $form->token), [
            '_nonce' => $this->freshNonce(),
            'first_name' => 'Ana',
            'email' => 'ana@example.com',
        ])->assertOk();

        Mail::assertSent(LeadConfirmationMail::class, fn ($mail) => $mail->hasTo('ana@example.com'));
    }

    public function test_form_custom_confirmation_message_is_used(): void
    {
        Mail::fake();
        $form = LeadForm::factory()->create([
            'confirmation_subject' => 'Recibido, {{lead}}',
            'confirmation_body' => 'Hola {{lead}}, gracias por escribir. Pronto te contactamos.',
        ]);

        $this->post(route('public.forms.submit', $form->token), [
            '_nonce' => $this->freshNonce(),
            'first_name' => 'Ana',
            'email' => 'ana@example.com',
        ])->assertOk();

        Mail::assertSent(LeadConfirmationMail::class, function ($mail) {
            return $mail->hasTo('ana@example.com')
                && str_contains($mail->subjectLine, 'Recibido, Ana')
                && str_contains($mail->body, 'gracias por escribir');
        });
    }

    public function test_turnstile_blocks_submission_without_token(): void
    {
        config(['services.turnstile.secret_key' => 'test-secret', 'services.turnstile.site_key' => 'test-site']);
        $form = LeadForm::factory()->create();

        $this->post(route('public.forms.submit', $form->token), [
            '_nonce' => $this->freshNonce(),
            'first_name' => 'Ana',
            'email' => 'ana@example.com',
        ])->assertStatus(422);

        $this->assertDatabaseMissing('leads', ['email' => 'ana@example.com']);
    }

    public function test_turnstile_allows_submission_with_valid_token(): void
    {
        config(['services.turnstile.secret_key' => 'test-secret', 'services.turnstile.site_key' => 'test-site']);
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true])]);

        $form = LeadForm::factory()->create();

        $this->post(route('public.forms.submit', $form->token), [
            '_nonce' => $this->freshNonce(),
            'first_name' => 'Ana',
            'email' => 'ana@example.com',
            'cf-turnstile-response' => 'dummy-token',
        ])->assertOk();

        $this->assertDatabaseHas('leads', ['email' => 'ana@example.com']);
    }

    public function test_new_lead_email_does_not_dump_company_model(): void
    {
        // Regresión: un lead recién creado sin columna `company` hacía que
        // $lead->company cayera en la relación tenant y volcara el modelo como JSON.
        $statusId = Status::where('order', 1)->value('id');
        $company = Company::create([
            'name' => 'MANT ELEK',
            'slug' => 'mant-elek-'.uniqid(),
            'brand_color' => '#0e4690',
            'timezone' => 'America/Mexico_City',
            'locale' => 'es',
            'active' => true,
        ]);

        app(Tenancy::class)->set($company->id);
        $lead = Lead::create([
            'first_name' => 'Arnulfo',
            'last_name' => 'Saldaña',
            'email' => 'arnulfo@example.com',
            'phone' => '8112859793',
            'status_id' => $statusId,
            'company_id' => $company->id,
        ]);
        app(Tenancy::class)->set(null);

        $html = (new LeadReceivedMail($lead))->render();

        $this->assertStringContainsString('Arnulfo Saldaña', $html);
        $this->assertStringNotContainsString('brand_color', $html);
        $this->assertStringNotContainsString('"slug"', $html);
    }

    public function test_confirmation_email_sends_when_lead_has_client_company(): void
    {
        // Regresión: la columna string `company` (empresa del cliente) ocultaba la
        // relación company() del tenant y rompía el envío del correo de confirmación.
        Mail::fake();

        $company = Company::create([
            'name' => 'Mi Empresa',
            'slug' => 'mi-empresa-test',
            'brand_color' => '#0e7490',
            'timezone' => 'America/Mexico_City',
            'locale' => 'es',
            'active' => true,
        ]);

        $lead = Lead::factory()->create([
            'company' => 'Addabra',
            'company_id' => $company->id,
            'email' => 'cliente@example.com',
        ]);

        app(LeadNotifier::class)->notifyClient($lead);

        Mail::assertSent(LeadConfirmationMail::class, fn ($mail) => $mail->hasTo('cliente@example.com'));
    }

    public function test_confirmation_email_sender_uses_company_name_and_email(): void
    {
        Mail::fake();

        $company = Company::create([
            'name' => 'Marca X',
            'slug' => 'marca-x-test',
            'brand_color' => '#0e7490',
            'from_email' => 'hola@marcax.com',
            'timezone' => 'America/Mexico_City',
            'locale' => 'es',
            'active' => true,
        ]);

        $lead = Lead::factory()->create([
            'company_id' => $company->id,
            'email' => 'cliente@example.com',
        ]);

        app(LeadNotifier::class)->notifyClient($lead);

        Mail::assertSent(LeadConfirmationMail::class, function ($mail) {
            $from = $mail->envelope()->from;

            return $from && $from->address === 'hola@marcax.com' && $from->name === 'Marca X';
        });
    }

    public function test_no_confirmation_email_without_client_email(): void
    {
        Mail::fake();
        $form = LeadForm::factory()->create([
            'fields' => [['key' => 'first_name', 'enabled' => true, 'required' => true, 'label' => 'Nombre']],
        ]);

        $this->post(route('public.forms.submit', $form->token), [
            '_nonce' => $this->freshNonce(),
            'first_name' => 'Ana',
        ])->assertOk();

        Mail::assertNothingSent();
    }

    public function test_form_notify_emails_override_recipients(): void
    {
        Mail::fake();
        $this->seed(RolePermissionSeeder::class);
        $admin = User::factory()->create(['active' => true]);
        $admin->assignRole('administrador');

        $form = LeadForm::factory()->create([
            'notify_emails' => ['ventas@aquakita.com', 'gerente@aquakita.com'],
        ]);

        $this->post(route('public.forms.submit', $form->token), [
            '_nonce' => $this->freshNonce(),
            'first_name' => 'Ana',
            'email' => 'ana@example.com',
        ])->assertOk();

        Mail::assertSent(LeadReceivedMail::class, fn ($m) => $m->hasTo('ventas@aquakita.com'));
        Mail::assertSent(LeadReceivedMail::class, fn ($m) => $m->hasTo('gerente@aquakita.com'));
        // El admin NO recibe el correo (el formulario lo sobreescribe), pero sí la campanita.
        Mail::assertNotSent(LeadReceivedMail::class, fn ($m) => $m->hasTo($admin->email));
        $this->assertDatabaseHas('lead_notifications', ['vendor_id' => $admin->id, 'type' => 'lead_recibido']);
    }

    public function test_honeypot_blocks_submission(): void
    {
        $form = LeadForm::factory()->create();

        $this->post(route('public.forms.submit', $form->token), [
            '_nonce' => $this->freshNonce(),
            'first_name' => 'Bot',
            'email' => 'bot@example.com',
            'website' => 'http://spam.example',
        ])->assertOk();

        $this->assertSame(0, Lead::count());
    }

    public function test_required_field_is_validated(): void
    {
        $form = LeadForm::factory()->create();

        $this->post(route('public.forms.submit', $form->token), [
            '_nonce' => $this->freshNonce(),
            'first_name' => '',
            'email' => 'sinnombre@example.com',
        ])->assertStatus(422);

        $this->assertSame(0, Lead::count());
    }

    public function test_missing_nonce_is_rejected(): void
    {
        $form = LeadForm::factory()->create();

        $this->post(route('public.forms.submit', $form->token), [
            'first_name' => 'Ana',
            'email' => 'ana@example.com',
        ])->assertStatus(422);

        $this->assertSame(0, Lead::count());
    }

    public function test_view_endpoint_records_an_impression(): void
    {
        $form = LeadForm::factory()->create();

        $this->post(route('public.forms.view', $form->token), [
            'page_url' => 'https://cliente.com/landing/promo',
        ])->assertNoContent();

        $this->assertSame(1, $form->fresh()->views_count);
        $this->assertDatabaseHas('form_views', [
            'lead_form_id' => $form->id,
            'company_id' => $form->company_id,
            'landing' => 'https://cliente.com/landing/promo',
            'views' => 1,
        ]);
    }

    public function test_views_of_same_page_and_day_increment_a_single_row(): void
    {
        $form = LeadForm::factory()->create();
        $payload = ['page_url' => 'https://cliente.com/a'];

        $this->post(route('public.forms.view', $form->token), $payload)->assertNoContent();
        $this->post(route('public.forms.view', $form->token), $payload)->assertNoContent();

        $this->assertSame(2, $form->fresh()->views_count);
        $this->assertSame(1, FormView::where('lead_form_id', $form->id)->count());
        $this->assertSame(2, (int) FormView::where('lead_form_id', $form->id)->value('views'));
    }

    public function test_view_without_origin_url_is_recorded_as_unknown(): void
    {
        $form = LeadForm::factory()->create();

        $this->post(route('public.forms.view', $form->token))->assertNoContent();

        $this->assertSame(1, $form->fresh()->views_count);
        $this->assertDatabaseHas('form_views', [
            'lead_form_id' => $form->id,
            'landing' => '',
            'views' => 1,
        ]);
    }

    public function test_conversion_and_bounce_rates_from_counts(): void
    {
        $form = LeadForm::factory()->create([
            'views_count' => 50,
            'submissions_count' => 10,
        ]);

        $this->assertSame(20.0, $form->conversionRate());
        $this->assertSame(80.0, $form->bounceRate());

        $empty = LeadForm::factory()->create(['views_count' => 0, 'submissions_count' => 0]);

        $this->assertSame(0.0, $empty->conversionRate());
        $this->assertSame(0.0, $empty->bounceRate());
    }

    public function test_conversion_is_capped_and_bounce_never_negative(): void
    {
        // Más envíos que vistas (p. ej. un lead sin su vista registrada) no debe
        // dar más de 100% de conversión ni rebote negativo.
        $form = LeadForm::factory()->create([
            'views_count' => 1,
            'submissions_count' => 2,
        ]);

        $this->assertSame(100.0, $form->conversionRate());
        $this->assertSame(0.0, $form->bounceRate());
    }
}
