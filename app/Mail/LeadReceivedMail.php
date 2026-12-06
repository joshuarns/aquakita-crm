<?php

namespace App\Mail;

use App\Models\Lead;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Aviso branded al equipo cuando llega un lead desde un formulario web,
 * con los datos del prospecto (estilo de la página web).
 */
class LeadReceivedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Lead $lead) {}

    public function envelope(): Envelope
    {
        $company = $this->lead->ownerCompany();
        $campaign = $this->lead->campaign?->name;

        $subject = $campaign
            ? "Nuevo lead [{$campaign}]: {$this->lead->full_name}"
            : 'Nuevo lead desde la web: '.$this->lead->full_name;

        return new Envelope(
            from: $company ? new Address($company->mailFromAddress(), $company->mailFromName()) : null,
            subject: $subject,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.lead-received',
            with: [
                'lead' => $this->lead->loadMissing(['country', 'projectType', 'source']),
                'company' => $this->lead->ownerCompany(),
            ],
        );
    }
}
