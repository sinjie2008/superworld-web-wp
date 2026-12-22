<?php
declare(strict_types=1);

namespace Superworld\Core\Forms;

/** Shared shortcode, browser and server rules taken from the reference components. */
final class FormConfig
{
    public static function types(): array
    {
        return [
            'general-inquiry' => 'General Inquiry',
            'request-for-quotation' => 'Request for Quotation',
            'technical-support' => 'Technical Support',
            'quality-complaint' => 'Quality / Complaint',
            'book-appointment' => 'Book An Appointment',
            'anonymous' => 'Anonymous',
        ];
    }

    public static function aliases(): array
    {
        return [
            'general' => 'general-inquiry', 'general inquiry' => 'general-inquiry',
            'quotation' => 'request-for-quotation', 'rfq' => 'request-for-quotation',
            'request for quotation' => 'request-for-quotation',
            'technical' => 'technical-support', 'technical support' => 'technical-support',
            'quality' => 'quality-complaint', 'complaint' => 'quality-complaint',
            'quality complaint' => 'quality-complaint', 'quality / complaint' => 'quality-complaint',
            'appointment' => 'book-appointment', 'book appointment' => 'book-appointment',
            'book an appointment' => 'book-appointment', 'anonymous' => 'anonymous',
        ];
    }

    public static function normalize(mixed $value): ?string
    {
        if (!is_string($value) || strlen($value) > 120) {
            return null;
        }
        $value = strtolower(trim($value));
        if (isset(self::types()[$value])) {
            return $value;
        }
        $value = preg_replace('/\s+/', ' ', (string) preg_replace('/[_+\-]+/', ' ', $value));
        return self::aliases()[$value] ?? null;
    }

    public static function normalizeType(mixed $value): ?string
    {
        return self::normalize($value);
    }

    public static function timelines(string $kind = 'support'): array
    {
        $options = ['1–3 months', '3–6 months', '6–12 months'];
        return $kind === 'support' ? [...$options, 'More than 12 months'] : $options;
    }

    public static function locations(): array
    {
        return ['Singapore Office', 'Hong Kong Office', 'Dongguan Office'];
    }

    public static function times(): array
    {
        return ['', '9:00 AM', '10:00 AM', '11:00 AM', '2:00 PM', '3:00 PM', '4:00 PM'];
    }

    public static function fields(): array
    {
        return [
            'fullname' => ['label' => 'Full Name', 'type' => 'text', 'autocomplete' => 'name', 'required' => true],
            'job' => ['label' => 'Job Title / Department', 'type' => 'text', 'autocomplete' => 'organization-title'],
            'phone' => ['label' => 'Phone Number', 'type' => 'tel', 'autocomplete' => 'tel'],
            'email' => ['label' => 'Business Email', 'type' => 'email', 'autocomplete' => 'email', 'required' => true],
            'company' => ['label' => 'Company Name', 'type' => 'text', 'autocomplete' => 'organization', 'required' => true],
            'industry' => ['label' => 'Industry', 'type' => 'text'],
            'country' => ['label' => 'Country / Region', 'type' => 'text', 'autocomplete' => 'country-name'],
            'timeline' => ['label' => 'Project Timeline', 'type' => 'select'],
            'website' => ['label' => 'Company Website', 'type' => 'url', 'autocomplete' => 'url'],
            'remarks' => ['label' => 'Overall remarks', 'type' => 'textarea'],
            'consent' => ['label' => 'Terms and conditions', 'type' => 'checkbox', 'required' => true],
            'appointment_location' => ['label' => 'Appointment Location', 'type' => 'select'],
            'preferred_date_1' => ['label' => 'Preferred Date 1', 'type' => 'date'],
            'preferred_time_1' => ['label' => 'Preferred Time 1', 'type' => 'select'],
            'preferred_date_2' => ['label' => 'Preferred Date 2', 'type' => 'date'],
            'preferred_time_2' => ['label' => 'Preferred Time 2', 'type' => 'select'],
        ];
    }

    public static function required(string $kind, string $type = 'general-inquiry'): array
    {
        if ($kind === 'inquiry') {
            return ['fullname', 'email', 'company', 'consent'];
        }
        $required = $type === 'anonymous' ? ['remarks', 'consent'] : ['fullname', 'email', 'company', 'remarks', 'consent'];
        return $type === 'book-appointment' ? [...$required, 'preferred_date_1'] : $required;
    }

    public static function clientConfig(): array
    {
        $required = [];
        foreach (self::types() as $slug => $label) {
            $required[$slug] = self::required('support', $slug);
        }
        return [
            'types' => self::types(), 'aliases' => self::aliases(), 'fields' => self::fields(),
            'timelines' => ['inquiry' => self::timelines('inquiry'), 'support' => self::timelines()],
            'locations' => self::locations(), 'times' => self::times(), 'required' => $required,
            'maxFileBytes' => 6 * 1024 * 1024,
            'extensions' => ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'png', 'jpg', 'jpeg'],
        ];
    }

    public static function validate(string $kind, string $type, array $fields, array $categories): array|\WP_Error
    {
        if (!in_array($kind, ['inquiry', 'support'], true) || ($kind === 'support' && !isset(self::types()[$type]))) {
            return new \WP_Error('superworld_form_type', 'Choose a supported form type.', ['status' => 422]);
        }
        if (count($fields) > 24 || count($categories) > 60 || !array_is_list($categories)) {
            return new \WP_Error('superworld_form_limits', 'Too many form fields or categories.', ['status' => 422]);
        }
        $errors = [];
        $clean = [];
        $known = self::fields();
        foreach ($fields as $key => $value) {
            if (!isset($known[$key])) {
                $errors['form'] = 'The form contains an unsupported field.';
                continue;
            }
            // Hidden personal information must never be saved for Anonymous submissions.
            if ($kind === 'support' && $type === 'anonymous' && !in_array($key, ['remarks', 'consent'], true)) {
                continue;
            }
            if (str_starts_with((string) $key, 'preferred_') || $key === 'appointment_location') {
                if ($kind !== 'support' || $type !== 'book-appointment') {
                    continue;
                }
            }
            if ($key === 'consent') {
                $clean[$key] = in_array($value, [true, 1, '1'], true);
                continue;
            }
            $maximum = match ($key) {
                'remarks' => 20000, 'website' => 2048, 'email' => 254, default => 500,
            };
            if (!is_string($value) || strlen($value) > $maximum) {
                $errors[$key] = $known[$key]['label'] . ' is invalid or too long.';
                continue;
            }
            $clean[$key] = $key === 'remarks' ? sanitize_textarea_field($value) : sanitize_text_field($value);
        }
        foreach (self::required($kind, $type) as $key) {
            if (!isset($clean[$key]) || $clean[$key] === '' || $clean[$key] === false) {
                $errors[$key] = $known[$key]['label'] . ' is required.';
            }
        }
        if (($clean['email'] ?? '') !== '' && !is_email($clean['email'])) {
            $errors['email'] = 'Enter a valid business email address.';
        }
        if (($clean['website'] ?? '') !== '') {
            $url = wp_parse_url($clean['website']);
            if (!filter_var($clean['website'], FILTER_VALIDATE_URL) || !is_array($url)
                || !in_array(strtolower($url['scheme'] ?? ''), ['http', 'https'], true)
                || isset($url['user']) || isset($url['pass'])) {
                $errors['website'] = 'Enter a valid http or https website address.';
            }
        }
        if (($clean['timeline'] ?? '') !== '' && !in_array($clean['timeline'], self::timelines($kind), true)) {
            $errors['timeline'] = 'Choose an available project timeline.';
        }
        if ($kind === 'support' && $type === 'book-appointment') {
            $event = null;
            $location = $fields['appointment_location'] ?? '';
            if (is_string($location) && str_starts_with($location, 'event:')) {
                // Check the exact option value. Never accept a browser's display text or snapshot.
                $event = EventAppointment::resolve(substr($location, 6));
                if (!$event) {
                    $errors['appointment_location'] = EventAppointment::UNAVAILABLE;
                } else {
                    $clean = array_replace($clean, $event);
                }
            } elseif (($clean['appointment_location'] ?? '') !== '' && !in_array($clean['appointment_location'], self::locations(), true)) {
                $errors['appointment_location'] = 'Choose an available appointment location.';
            }
            foreach (['preferred_date_1', 'preferred_date_2'] as $key) {
                if (($clean[$key] ?? '') === '') {
                    continue;
                }
                $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $clean[$key]);
                if (!$date || $date->format('Y-m-d') !== $clean[$key] || ($event && $fields[$key] !== $clean[$key])) {
                    $errors[$key] = 'Enter a valid date.';
                } elseif ($event && ($clean[$key] < $event['event_start'] || $clean[$key] > $event['event_end'])) {
                    $errors[$key] = 'Choose a date during the selected event.';
                }
            }
            foreach (['preferred_time_1', 'preferred_time_2'] as $key) {
                if (isset($clean[$key]) && !in_array($clean[$key], self::times(), true)) {
                    $errors[$key] = 'Choose an available appointment time.';
                }
            }
        }
        $selected = [];
        foreach ($categories as $category) {
            if (!is_array($category) || count($category) > 3 || !isset($category['id'])
                || (!is_int($category['id']) && !is_string($category['id']))
                || !is_string($category['partNumber'] ?? '') || strlen($category['partNumber'] ?? '') > 500) {
                $errors['categories'] = 'Choose valid product categories.';
                continue;
            }
            $id = (string) $category['id'];
            if ($id !== 'other' && !preg_match('/\A[1-9][0-9]{0,9}\z/D', $id)) {
                $errors['categories'] = 'Choose valid product categories.';
                continue;
            }
            $partNumber = sanitize_text_field($category['partNumber'] ?? '');
            if ($id === 'other' && $partNumber === '') {
                $errors['categories'] = 'Please specify the other product category.';
            }
            $selected[$id] = ['id' => $id, 'partNumber' => $partNumber];
        }
        if ($kind === 'inquiry' && $selected !== []) {
            $errors['categories'] = 'Inquiry products are selected through the cart.';
        }
        return $errors !== [] ? new \WP_Error('superworld_form_validation', 'Please correct the highlighted fields.', ['status' => 422, 'fields' => $errors])
            : ['fields' => $clean, 'categories' => array_values($selected)];
    }
}
