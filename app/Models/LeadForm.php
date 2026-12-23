<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Formulario web embebible que captura leads desde sitios externos.
 */
class LeadForm extends Model
{
    use BelongsToCompany;
    use HasFactory;

    protected $guarded = ['id'];

    /**
     * La imagen del avatar (base64) no se serializa: se sirve por su propia ruta.
     *
     * @var list<string>
     */
    protected $hidden = ['launcher_avatar_image'];

    /**
     * URL del avatar del widget: la imagen subida, la URL antigua o el logo de la empresa.
     */
    public function avatarUrl(): string
    {
        if (filled($this->launcher_avatar_image)) {
            return route('public.forms.avatar', ['token' => $this->token, 'v' => $this->updated_at?->timestamp]);
        }

        return $this->launcher_avatar ?: ($this->company?->logoUrl() ?? route('brand.logo'));
    }

    protected function casts(): array
    {
        return [
            'fields' => 'array',
            'allowed_domains' => 'array',
            'notify_emails' => 'array',
            'active' => 'boolean',
            'border_radius' => 'integer',
            'padding' => 'integer',
            'field_radius' => 'integer',
        ];
    }

    /**
     * Valores de estilo del formulario, con los valores por defecto aplicados.
     *
     * @return array{bg: string, text: string, border: string, radius: int, padding: int, field_radius: int}
     */
    public function style(): array
    {
        return [
            'bg' => $this->bg_color ?: '#ffffff',
            'text' => $this->text_color ?: '#1f2937',
            'border' => $this->border_color ?: '#e5e7eb',
            'radius' => $this->border_radius ?? 14,
            'padding' => $this->padding ?? 24,
            'field_radius' => $this->field_radius ?? 9,
        ];
    }

    /**
     * Campos disponibles y su configuración por defecto.
     *
     * @return array<string, array{label: string, type: string, catalog?: class-string, locked?: bool}>
     */
    public static function availableFields(): array
    {
        return [
            'first_name' => ['label' => 'Nombre', 'type' => 'text', 'locked' => true],
            'last_name' => ['label' => 'Apellido', 'type' => 'text'],
            'company' => ['label' => 'Empresa', 'type' => 'text'],
            'email' => ['label' => 'Correo electrónico', 'type' => 'email'],
            'phone' => ['label' => 'Teléfono', 'type' => 'tel'],
            'project_type_id' => ['label' => 'Tipo de proyecto', 'type' => 'text', 'resolve' => ProjectType::class],
            'country_id' => ['label' => 'País', 'type' => 'text', 'resolve' => Country::class],
            'description' => ['label' => 'Mensaje', 'type' => 'textarea'],
        ];
    }

    /**
     * Configuración por defecto de campos para un formulario nuevo.
     *
     * @return array<int, array{key: string, enabled: bool, required: bool, label: string}>
     */
    public static function defaultFields(): array
    {
        $defaults = [
            'first_name' => ['enabled' => true, 'required' => true],
            'last_name' => ['enabled' => true, 'required' => false],
            'email' => ['enabled' => true, 'required' => true],
            'phone' => ['enabled' => true, 'required' => false],
            'company' => ['enabled' => false, 'required' => false],
            'project_type_id' => ['enabled' => false, 'required' => false],
            'country_id' => ['enabled' => false, 'required' => false],
            'description' => ['enabled' => true, 'required' => false],
        ];

        $fields = [];
        foreach (static::availableFields() as $key => $meta) {
            $config = $defaults[$key] ?? ['enabled' => false, 'required' => false];
            $fields[] = [
                'key' => $key,
                'enabled' => $config['enabled'],
                'required' => $config['required'],
                'label' => $meta['label'],
            ];
        }

        return $fields;
    }

    /**
     * Campos activos del formulario, con su metadata resuelta.
     *
     * @return array<int, array{key: string, required: bool, label: string, type: string, catalog?: class-string}>
     */
    public function enabledFields(): array
    {
        $available = static::availableFields();
        $configured = $this->fields ?: static::defaultFields();

        $result = [];
        foreach ($configured as $field) {
            $key = $field['key'] ?? null;
            if ($key === null || ! isset($available[$key]) || empty($field['enabled'])) {
                continue;
            }

            $result[] = [
                'key' => $key,
                'required' => (bool) ($field['required'] ?? false),
                'label' => $field['label'] ?: $available[$key]['label'],
                'type' => $available[$key]['type'],
                'catalog' => $available[$key]['catalog'] ?? null,
                'resolve' => $available[$key]['resolve'] ?? null,
            ];
        }

        return $result;
    }

    public function isFloating(): bool
    {
        return $this->display_mode === 'floating';
    }

    /**
     * Idiomas disponibles para los textos fijos del formulario/widget.
     *
     * @return array<string, string>
     */
    public static function availableLocales(): array
    {
        return ['es' => 'Español', 'en' => 'English', 'pt' => 'Português'];
    }

    /**
     * Textos fijos del formulario/widget para un idioma.
     *
     * @return array<string, string>
     */
    public static function strings(?string $locale): array
    {
        $all = [
            'es' => [
                'select' => 'Selecciona…',
                'honeypot' => 'No llenar este campo',
                'submit' => 'Enviar',
                'sending' => 'Enviando…',
                'thanks' => '¡Gracias!',
                'success_default' => 'Hemos recibido tus datos. Te contactaremos pronto.',
                'whatsapp' => 'Continuar por WhatsApp',
                'form_title' => 'Formulario de contacto',
                'online' => 'En línea · normalmente responde en minutos',
                'close' => 'Cerrar',
                'greeting_default' => '¿En qué podemos ayudarte?',
                'error_rate' => 'Demasiados envíos. Intenta de nuevo en un momento.',
                'error_nonce' => 'La sesión del formulario expiró. Recarga la página e inténtalo de nuevo.',
                'error_domain' => 'Este formulario no está autorizado para este dominio.',
                'error_captcha' => 'No pudimos verificar que eres humano. Recarga la página e inténtalo de nuevo.',
                'wa_greeting' => 'Hola, soy :name.',
                'wa_visiting' => 'Estoy visitando la página',
                'wa_phone' => 'Tel',
                'wa_email' => 'Correo',
                'wa_write' => 'Escriba su mensaje:',
            ],
            'en' => [
                'select' => 'Select…',
                'honeypot' => 'Do not fill this field',
                'submit' => 'Send',
                'sending' => 'Sending…',
                'thanks' => 'Thank you!',
                'success_default' => 'We received your information. We will contact you soon.',
                'whatsapp' => 'Continue on WhatsApp',
                'form_title' => 'Contact form',
                'online' => 'Online · usually replies within minutes',
                'close' => 'Close',
                'greeting_default' => 'How can we help you?',
                'error_rate' => 'Too many submissions. Please try again shortly.',
                'error_nonce' => 'The form session expired. Please reload the page and try again.',
                'error_domain' => 'This form is not authorized for this domain.',
                'error_captcha' => 'We could not verify you are human. Please reload the page and try again.',
                'wa_greeting' => 'Hi, I am :name.',
                'wa_visiting' => 'I am visiting the page',
                'wa_phone' => 'Phone',
                'wa_email' => 'Email',
                'wa_write' => 'Type your message:',
            ],
            'pt' => [
                'select' => 'Selecione…',
                'honeypot' => 'Não preencha este campo',
                'submit' => 'Enviar',
                'sending' => 'Enviando…',
                'thanks' => 'Obrigado!',
                'success_default' => 'Recebemos seus dados. Entraremos em contato em breve.',
                'whatsapp' => 'Continuar no WhatsApp',
                'form_title' => 'Formulário de contato',
                'online' => 'Online · normalmente responde em minutos',
                'close' => 'Fechar',
                'greeting_default' => 'Como podemos ajudar?',
                'error_rate' => 'Muitos envios. Tente novamente em instantes.',
                'error_nonce' => 'A sessão do formulário expirou. Recarregue a página e tente novamente.',
                'error_domain' => 'Este formulário não está autorizado para este domínio.',
                'error_captcha' => 'Não foi possível verificar que você é humano. Recarregue a página e tente novamente.',
                'wa_greeting' => 'Olá, sou :name.',
                'wa_visiting' => 'Estou visitando a página',
                'wa_phone' => 'Tel',
                'wa_email' => 'E-mail',
                'wa_write' => 'Escreva sua mensagem:',
            ],
        ];

        return $all[$locale] ?? $all['es'];
    }

    /**
     * @return array<string, string>
     */
    public function uiStrings(): array
    {
        return static::strings($this->locale);
    }

    public static function generateToken(): string
    {
        do {
            $token = Str::random(32);
        } while (static::where('token', $token)->exists());

        return $token;
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    public function views(): HasMany
    {
        return $this->hasMany(FormView::class);
    }

    /**
     * Registra una impresión del formulario (lo vio un visitante), agregada por
     * día y por página de origen, e incrementa el contador rápido de vistas.
     */
    public function recordView(?string $landing): void
    {
        $key = Str::limit((string) $landing, 250, '');

        $row = $this->views()->firstOrCreate(
            ['landing' => $key, 'day' => now()->toDateString()],
            ['views' => 0, 'company_id' => $this->company_id],
        );

        $row->increment('views');
        $this->increment('views_count');
    }

    /**
     * Porcentaje de visitantes que, tras ver el formulario, enviaron sus datos.
     */
    public function conversionRate(): float
    {
        if ($this->views_count <= 0) {
            return 0.0;
        }

        // Acotamos a 100%: un envío sin su vista registrada (JS bloqueado, lead
        // antiguo) no debe empujar la conversión por encima del 100%.
        return round(min(100, $this->submissions_count / $this->views_count * 100), 1);
    }

    /**
     * Tasa de rebote: visitantes que vieron el formulario y no enviaron nada.
     */
    public function bounceRate(): float
    {
        if ($this->views_count <= 0) {
            return 0.0;
        }

        return round(max(0, 100 - $this->conversionRate()), 1);
    }
}
