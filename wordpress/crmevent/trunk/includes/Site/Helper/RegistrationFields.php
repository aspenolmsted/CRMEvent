<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\CrmEvent\Site\Helper;

defined('ABSPATH') || exit;

use Alliance\CrmEvent\Compat\ComponentHelper;

class RegistrationFields
{
    private const TYPES = array('text', 'email', 'phone', 'number', 'date', 'textarea', 'select', 'radio', 'checkbox');

    /**
     * Parsed custom field definitions from the custom_fields option.
     *
     * Format: one field per line: Label|crm_field|type|options|required
     *
     * @return array<int, array<string, mixed>>
     */
    public static function definitions(): array
    {
        $options = ComponentHelper::getParams();

        return self::parse((string) $options->get('custom_fields', ''));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function parse(string $raw): array
    {
        $fields = array();
        foreach (preg_split('/\r\n|\r|\n/', $raw) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            $parts = array_map('trim', explode('|', $line));
            $label     = (string) ($parts[0] ?? '');
            $crmField  = (string) ($parts[1] ?? '');
            $type      = strtolower((string) ($parts[2] ?? 'text'));
            $optsRaw   = (string) ($parts[3] ?? '');
            $required  = in_array(strtolower((string) ($parts[4] ?? '')), array('1', 'yes', 'true', 'required'), true);

            if ($label === '' || !preg_match('/^[a-zA-Z0-9_]+$/', $crmField)) {
                continue;
            }
            if (!in_array($type, self::TYPES, true)) {
                $type = 'text';
            }

            $options = array();
            foreach (explode(',', $optsRaw) as $opt) {
                $opt = trim($opt);
                if ($opt === '') {
                    continue;
                }
                $eq = strpos($opt, '=');
                if ($eq !== false) {
                    $options[] = array('value' => trim(substr($opt, 0, $eq)), 'label' => trim(substr($opt, $eq + 1)));
                } else {
                    $options[] = array('value' => $opt, 'label' => $opt);
                }
            }
            if ($options === array()) {
                $options = array(array('value' => '1', 'label' => 'Yes'));
            }

            $fields[] = array(
                'label'     => $label,
                'crm_field' => $crmField,
                'type'      => $type,
                'options'   => $options,
                'required'  => $required,
                'input'     => 'cf_' . strtolower($crmField),
            );
        }

        return $fields;
    }

    public static function showBadgeName(): bool
    {
        $options = ComponentHelper::getParams();

        return (string) $options->get('show_badge_name', '1') !== '0';
    }

    /**
     * Echo the custom field inputs for the registration/package forms.
     */
    public static function render(): void
    {
        $fields = self::definitions();
        if ($fields === array()) {
            return;
        }
        ?>
        <div class="border-top pt-3 mb-3">
            <?php foreach ($fields as $field) : ?>
                <?php
                $id       = 'crmevent-cf-' . preg_replace('/[^a-zA-Z0-9_\-]/', '-', $field['input']);
                $required = !empty($field['required']) ? ' required' : '';
                $reqMark  = !empty($field['required']) ? ' *' : '';
                ?>
                <div class="mb-2">
                    <label for="<?php echo esc_attr($id); ?>" class="form-label small fw-semibold mb-1">
                        <?php echo esc_html($field['label'] . $reqMark); ?>
                    </label>
                    <?php if ($field['type'] === 'textarea') : ?>
                        <textarea name="<?php echo esc_attr($field['input']); ?>" id="<?php echo esc_attr($id); ?>"
                            class="form-control form-control-sm" rows="2"<?php echo $required; ?>></textarea>
                    <?php elseif ($field['type'] === 'select') : ?>
                        <select name="<?php echo esc_attr($field['input']); ?>" id="<?php echo esc_attr($id); ?>"
                            class="form-select form-select-sm"<?php echo $required; ?>>
                            <option value="">—</option>
                            <?php foreach ($field['options'] as $opt) : ?>
                                <option value="<?php echo esc_attr($opt['value']); ?>">
                                    <?php echo esc_html($opt['label']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php elseif ($field['type'] === 'radio') : ?>
                        <div class="d-flex flex-wrap gap-3">
                            <?php foreach ($field['options'] as $opt) : ?>
                                <?php $radioId = $id . '-' . preg_replace('/[^a-zA-Z0-9_\-]/', '-', $opt['value']); ?>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio"
                                        name="<?php echo esc_attr($field['input']); ?>" id="<?php echo esc_attr($radioId); ?>"
                                        value="<?php echo esc_attr($opt['value']); ?>"<?php echo $required; ?>>
                                    <label class="form-check-label small" for="<?php echo esc_attr($radioId); ?>">
                                        <?php echo esc_html($opt['label']); ?>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php elseif ($field['type'] === 'checkbox') : ?>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox"
                                name="<?php echo esc_attr($field['input']); ?>" id="<?php echo esc_attr($id); ?>"
                                value="<?php echo esc_attr($field['options'][0]['value']); ?>">
                            <label class="form-check-label small" for="<?php echo esc_attr($id); ?>">
                                <?php echo esc_html($field['label']); ?>
                            </label>
                        </div>
                    <?php else : ?>
                        <input type="<?php echo esc_attr($field['type']); ?>" name="<?php echo esc_attr($field['input']); ?>"
                            id="<?php echo esc_attr($id); ?>" class="form-control form-control-sm"<?php echo $required; ?>>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <?php
    }

    /**
     * Collect submitted custom field values, keyed by SuiteCRM field name.
     *
     * @return array<string, string>
     * @throws \RuntimeException when a required field is missing or empty.
     */
    public static function collect($input): array
    {
        $values = array();
        foreach (self::definitions() as $field) {
            $value = trim((string) $input->getString($field['input'], ''));

            if ($field['type'] === 'checkbox') {
                if ($value !== '') {
                    $values[$field['crm_field']] = $value;
                }
                continue;
            }

            if ($value === '' && !empty($field['required'])) {
                throw new \RuntimeException($field['label'] . ' is required.');
            }
            if ($value !== '') {
                $values[$field['crm_field']] = $value;
            }
        }

        return $values;
    }
}
