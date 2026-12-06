<?php

namespace Tests\Feature;

use App\Mail\LeadReceivedMail;
use App\Models\Campaign;
use App\Models\Company;
use App\Models\Lead;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class MailBrandingTest extends TestCase
{
    use RefreshDatabase;

    private function company(string $name): Company
    {
        return Company::create([
            'name' => $name,
            'slug' => Str::slug($name).'-'.uniqid(),
            'brand_color' => '#123456',
            'timezone' => 'America/Mexico_City',
            'locale' => 'es',
            'active' => true,
        ]);
    }

    public function test_mail_shows_company_name_and_never_the_platform_logo(): void
    {
        $company = $this->company('MANT ELEK');

        app(Tenancy::class)->set($company->id);
        $lead = Lead::factory()->create(['company_id' => $company->id]);
        app(Tenancy::class)->set(null);

        $html = (new LeadReceivedMail($lead))->render();

        // Sin logo propio, la cabecera muestra el nombre de la empresa…
        $this->assertStringContainsString('MANT ELEK', $html);
        // …y nunca incrusta una imagen (que sería el logo por defecto de la plataforma).
        $this->assertStringNotContainsString('cid:', $html);
    }

    public function test_team_mail_shows_origin_page_url(): void
    {
        $company = $this->company('ACME');

        app(Tenancy::class)->set($company->id);
        $lead = Lead::factory()->create([
            'company_id' => $company->id,
            'landing' => 'https://cliente.com/landing/promo',
        ]);
        app(Tenancy::class)->set(null);

        $html = (new LeadReceivedMail($lead))->render();

        $this->assertStringContainsString('Formulario enviado desde', $html);
        $this->assertStringContainsString('https://cliente.com/landing/promo', $html);
    }

    public function test_team_mail_subject_includes_campaign_name(): void
    {
        $company = $this->company('ACME');

        app(Tenancy::class)->set($company->id);
        $campaign = Campaign::create([
            'company_id' => $company->id,
            'name' => 'ARNULFO',
        ]);
        $lead = Lead::factory()->create([
            'company_id' => $company->id,
            'campaign_id' => $campaign->id,
        ]);

        $subject = (new LeadReceivedMail($lead))->envelope()->subject;
        app(Tenancy::class)->set(null);

        $this->assertStringContainsString('ARNULFO', $subject);
        $this->assertStringContainsString($lead->full_name, $subject);
    }

    public function test_team_mail_subject_falls_back_without_campaign(): void
    {
        $company = $this->company('ACME');

        app(Tenancy::class)->set($company->id);
        $lead = Lead::factory()->create([
            'company_id' => $company->id,
            'campaign_id' => null,
        ]);

        $subject = (new LeadReceivedMail($lead))->envelope()->subject;
        app(Tenancy::class)->set(null);

        $this->assertStringContainsString('Nuevo lead desde la web', $subject);
    }
}
