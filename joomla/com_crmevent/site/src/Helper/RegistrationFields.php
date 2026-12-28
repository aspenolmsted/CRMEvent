<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\Component\Crmevent\Site\Helper;

defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;

class RegistrationFields
{
    private const TYPES = array('text', 'email', 'phone', 'number', 'date', 'textarea', 'select', 'radio', 'checkbox');

    /**
     * Parsed custom field definitions from the component's custom_fields option.
     *
     * Format: one field per line: Label|crm_field|type|options|required
     */
    public static function definitions(): array
    {
        $params = ComponentHelper::getParams('com_crmevent');

        return self::parse((string) $params->get('custom_fields', ''));
    }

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
        $params = ComponentHelper::getParams('com_crmevent');

        return (string) $params->get('show_badge_name', '1') !== '0';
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
                $required = $field['required'] ? ' required' : '';
                $reqMark  = $field['required'] ? ' *' : '';
                ?>
                <div class="mb-2">
                    <label for="<?php echo $id; ?>" class="form-label small fw-semibold mb-1">
                        <?php echo htmlspecialchars($field['label'] . $reqMark, ENT_QUOTES, 'UTF-8'); ?>
                    </label>
                    <?php if ($field['type'] === 'textarea') : ?>
                        <textarea name="<?php echo $field['input']; ?>" id="<?php echo $id; ?>"
                            class="form-control form-control-sm" rows="2"<?php echo $required; ?>></textarea>
                    <?php elseif ($field['type'] === 'select') : ?>
                        <select name="<?php echo $field['input']; ?>" id="<?php echo $id; ?>"
                            class="form-select form-select-sm"<?php echo $required; ?>>
                            <option value="">—</option>
                            <?php foreach ($field['options'] as $opt) : ?>
                                <option value="<?php echo htmlspecialchars($opt['value'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <?php echo htmlspecialchars($opt['label'], ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php elseif ($field['type'] === 'radio') : ?>
                        <div class="d-flex flex-wrap gap-3">
                            <?php foreach ($field['options'] as $opt) : ?>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio"
                                        name="<?php echo $field['input']; ?>" id="<?php echo $id . '-' . preg_replace('/[^a-zA-Z0-9_\-]/', '-', $opt['value']); ?>"
                                        value="<?php echo htmlspecialchars($opt['value'], ENT_QUOTES, 'UTF-8'); ?>"<?php echo $required; ?>>
                                    <label class="form-check-label small"
                                        for="<?php echo $id . '-' . preg_replace('/[^a-zA-Z0-9_\-]/', '-', $opt['value']); ?>">
                                        <?php echo htmlspecialchars($opt['label'], ENT_QUOTES, 'UTF-8'); ?>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php elseif ($field['type'] === 'checkbox') : ?>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox"
                                name="<?php echo $field['input']; ?>" id="<?php echo $id; ?>"
                                value="<?php echo htmlspecialchars($field['options'][0]['value'], ENT_QUOTES, 'UTF-8'); ?>">
                            <label class="form-check-label small" for="<?php echo $id; ?>">
                                <?php echo htmlspecialchars($field['label'], ENT_QUOTES, 'UTF-8'); ?>
                            </label>
                        </div>
                    <?php else : ?>
                        <input type="<?php echo $field['type']; ?>" name="<?php echo $field['input']; ?>"
                            id="<?php echo $id; ?>" class="form-control form-control-sm"<?php echo $required; ?>>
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
            $raw = $input->get($field['input'], '');
            $value = is_scalar($raw) ? trim((string) $raw) : '';
            $value = trim(strip_tags($value));

            if ($field['type'] === 'checkbox') {
                if ($value !== '') {
                    $values[$field['crm_field']] = $value;
                }
                continue;
            }

            if ($value === '' && $field['required']) {
                throw new \RuntimeException($field['label'] . ' is required.');
            }
            if ($value !== '') {
                $values[$field['crm_field']] = $value;
            }
        }

        return $values;
    }
}
