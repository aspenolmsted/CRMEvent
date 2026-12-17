<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'include/MVC/View/SugarView.php';
require_once 'modules/ev_TicketTypes/CRMEventTicketTypePricing.php';

class ev_TicketTypesViewConfigurePrices extends SugarView
{
    private $ticketType;
    private $error = '';
    private $saved = false;
    private $prices = [];
    private $seatTypeOptions = [];
    private $submitted = null;

    private function optionId($value): string
    {
        return rtrim(strtr(base64_encode((string) $value), '+/', '-_'), '=');
    }

    private function fingerprint(): string
    {
        return hash('sha256', json_encode([
            $this->ticketType->seat_type_prices ?? null,
            $this->ticketType->seat_type ?? null,
            $this->ticketType->price ?? null,
            $this->ticketType->currency_id ?? null,
        ]));
    }

    public function preDisplay()
    {
        global $mod_strings, $app_list_strings;
        if (!ACLController::checkAccess('ev_TicketTypes', 'edit', true)) {
            ACLController::displayNoAccess();
            sugar_die('');
        }
        $id = $_REQUEST['record'] ?? '';
        if ($id === '' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
            $id = $_REQUEST['return_id'] ?? '';
        }
        $this->ticketType = BeanFactory::getBean('ev_TicketTypes', is_string($id) ? $id : '');
        if (!$this->ticketType || empty($this->ticketType->id) || !empty($this->ticketType->deleted)) {
            sugar_die($mod_strings['LBL_ASSIGN_TYPE_NOT_FOUND']);
        }
        if (!$this->ticketType->ACLAccess('edit')) {
            ACLController::displayNoAccess();
            sugar_die('');
        }
        parent::preDisplay();
        try {
            $this->prices = CRMEventTicketTypePricing::prices($this->ticketType);
        } catch (InvalidArgumentException $e) {
            $this->error = $mod_strings['LBL_CONFIGURE_PRICES_CORRUPT'];
            return;
        }
        foreach (($app_list_strings['ev_seat_type_dom'] ?? []) as $key => $label) {
            if ((string) $key !== '') {
                $this->seatTypeOptions[(string) $key] = (string) $label;
            }
        }
        foreach ($this->prices as $key => $value) {
            if (!array_key_exists($key, $this->seatTypeOptions)) {
                $this->seatTypeOptions[$key] = (string) $key;
            }
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return;
        }
        $id = (string) $this->ticketType->id;
        $form = $_SESSION['crmevent_pricing_tokens'][$id] ?? null;
        $token = $_POST['pricing_token'] ?? null;
        if (!is_array($form) || !is_string($token) || !isset($form['token'], $form['fingerprint'])
            || !hash_equals($form['token'], $token) || !hash_equals($form['fingerprint'], $this->fingerprint())) {
            $this->error = $mod_strings['LBL_CONFIGURE_PRICES_CHANGED'];
            return;
        }
        unset($_SESSION['crmevent_pricing_tokens'][$id]);

        $mode = $_POST['pricing_mode'] ?? '';
        if ($mode === 'legacy') {
            $encoded = '';
        } elseif ($mode === 'custom') {
            $selected = $_POST['seat_types'] ?? [];
            $amounts = $_POST['amounts'] ?? [];
            if (!is_array($selected) || !is_array($amounts)) {
                $this->error = $mod_strings['LBL_CONFIGURE_PRICES_INVALID'];
                return;
            }
            $this->submitted = ['selected' => $selected, 'amounts' => $amounts];
            $values = [];
            $ids = [];
            foreach ($this->seatTypeOptions as $key => $label) {
                $ids[$this->optionId($key)] = $key;
            }
            foreach ($selected as $optionId) {
                if (!is_string($optionId) || !array_key_exists($optionId, $ids)
                    || array_key_exists($ids[$optionId], $values) || !isset($amounts[$optionId])
                    || !is_string($amounts[$optionId])
                    || !preg_match('/^(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?$/D', $amounts[$optionId])
                    || !is_finite((float) $amounts[$optionId])) {
                    $this->error = $mod_strings['LBL_CONFIGURE_PRICES_INVALID'];
                    return;
                }
                $values[$ids[$optionId]] = (float) $amounts[$optionId];
            }
            $encoded = json_encode((object) $values);
            if ($encoded === false) {
                $this->error = $mod_strings['LBL_CONFIGURE_PRICES_INVALID'];
                return;
            }
        } else {
            $this->error = $mod_strings['LBL_CONFIGURE_PRICES_INVALID'];
            return;
        }
        $this->ticketType->seat_type_prices = $encoded;
        try {
            if (!$this->ticketType->save()) {
                throw new RuntimeException('Ticket type save returned no ID.');
            }
            $this->prices = CRMEventTicketTypePricing::prices($this->ticketType);
            $this->submitted = null;
            $this->saved = true;
        } catch (Throwable $e) {
            $GLOBALS['log']->error('Unable to save ticket type pricing: ' . $e->getMessage());
            $this->error = $mod_strings['LBL_CONFIGURE_PRICES_FAILED'];
        }
    }

    private function h($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    public function display()
    {
        global $mod_strings;
        echo '<h2>' . $this->h($mod_strings['LBL_CONFIGURE_PRICES']) . ': ' . $this->h($this->ticketType->name) . '</h2>';
        if ($this->error !== '') {
            echo '<p class="error" role="alert">' . $this->h($this->error) . '</p>';
        }
        if ($this->saved) {
            echo '<p role="status">' . $this->h($mod_strings['LBL_CONFIGURE_PRICES_SAVED']) . '</p>';
        }
        if ($this->error !== $mod_strings['LBL_CONFIGURE_PRICES_CORRUPT']) {
            $token = bin2hex(random_bytes(32));
            $_SESSION['crmevent_pricing_tokens'][(string) $this->ticketType->id] = [
                'token' => $token, 'fingerprint' => $this->fingerprint(),
            ];
            echo '<p>' . $this->h($mod_strings['LBL_CONFIGURE_PRICES_HELP']) . '</p>';
            echo '<form method="post" action="index.php">';
            foreach (['module' => 'ev_TicketTypes', 'action' => 'ConfigurePrices', 'record' => $this->ticketType->id, 'pricing_token' => $token] as $name => $value) {
                echo '<input type="hidden" name="' . $this->h($name) . '" value="' . $this->h($value) . '">';
            }
            echo '<table class="list view"><thead><tr><th>' . $this->h($mod_strings['LBL_SEAT_TYPE']) . '</th><th>' . $this->h($mod_strings['LBL_PRICE']) . '</th></tr></thead><tbody>';
            foreach ($this->seatTypeOptions as $key => $label) {
                $optionId = $this->optionId($key);
                $selected = $this->submitted === null
                    ? array_key_exists($key, $this->prices)
                    : in_array($optionId, $this->submitted['selected'], true);
                $amount = $this->submitted === null
                    ? ($selected ? $this->prices[$key] : '')
                    : ($this->submitted['amounts'][$optionId] ?? '');
                if (!is_string($amount) && !is_numeric($amount)) {
                    $amount = '';
                }
                echo '<tr><td><label><input type="checkbox" name="seat_types[]" value="' . $this->h($optionId) . '"' . ($selected ? ' checked' : '') . '> ' . $this->h($label) . '</label></td>';
                echo '<td><input type="number" min="0" step="any" name="amounts[' . $this->h($optionId) . ']" aria-label="' . $this->h($label . ' ' . $mod_strings['LBL_PRICE']) . '" value="' . $this->h($amount) . '"></td></tr>';
            }
            echo '</tbody></table><p><button class="button primary" name="pricing_mode" value="custom" type="submit">' . $this->h($mod_strings['LBL_CONFIGURE_PRICES_SAVE']) . '</button> ';
            echo '<button class="button" name="pricing_mode" value="legacy" type="submit">' . $this->h($mod_strings['LBL_CONFIGURE_PRICES_LEGACY']) . '</button></p></form>';
        }
        $url = 'index.php?module=ev_TicketTypes&action=DetailView&record=' . rawurlencode((string) $this->ticketType->id);
        echo '<p><a href="' . $this->h($url) . '">' . $this->h($mod_strings['LBL_ASSIGN_RETURN']) . '</a></p>';
    }
}
