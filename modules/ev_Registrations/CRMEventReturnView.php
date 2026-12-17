<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'include/MVC/View/SugarView.php';
require_once 'modules/ev_Registrations/CRMEventStaffReturnService.php';

abstract class CRMEventReturnView extends SugarView
{
    private $recordId = '';
    private $error = '';
    private $choices = null;
    private $preview = null;
    private $completed = null;

    abstract protected function returnModule(): string;

    public function preDisplay()
    {
        parent::preDisplay();
        $post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
        $id = $post ? ($_POST['record'] ?? '')
            : ($_GET['record'] ?? ($_REQUEST['record'] ?? ($_GET['return_id'] ?? ($_REQUEST['return_id'] ?? ''))));
        if (!is_string($id) || !preg_match('/\A[a-zA-Z0-9-]{1,36}\z/D', $id)) {
            $this->error = 'Invalid return record.';
            return;
        }
        $this->recordId = $id;
        $module = $this->returnModule();
        $key = $module . ':' . $id;
        try {
            if (!$post) {
                unset($_SESSION['crmevent_return_forms'][$key]);
                $this->choices = CRMEventStaffReturnService::run($module, $id);
                $_SESSION['crmevent_return_forms'][$key] = ['token' => bin2hex(random_bytes(32))];
                return;
            }
            $form = $_SESSION['crmevent_return_forms'][$key] ?? null;
            $token = $_POST['return_token'] ?? null;
            if (!is_array($form) || !is_string($token) || !isset($form['token'])
                || !hash_equals($form['token'], $token)) {
                throw new RuntimeException('The return form has expired. Reload the record.');
            }
            $step = $_POST['step'] ?? '';
            if ($step === 'preview') {
                $selected = $_POST['tickets'] ?? [];
                $mode = $_POST['mode'] ?? '';
                $reference = $_POST['reference'] ?? '';
                if (!is_array($selected) || !is_string($mode) || !is_string($reference)) {
                    throw new RuntimeException('Invalid return options.');
                }
                $request = [
                    'selected' => array_values($selected),
                    'mode' => $mode,
                    'reference' => trim($reference),
                    'include_fee' => ($_POST['include_fee'] ?? '') === '1',
                    'override' => ($_POST['override'] ?? '') === '1',
                ];
                $this->preview = CRMEventStaffReturnService::run($module, $id, $request);
                $_SESSION['crmevent_return_forms'][$key]['request'] = $request;
                $_SESSION['crmevent_return_forms'][$key]['fingerprint'] = $this->preview['fingerprint'];
            } elseif ($step === 'confirm') {
                if (($_POST['confirm_treatment'] ?? '') !== '1' || !isset($form['request'], $form['fingerprint'])
                    || !is_array($form['request']) || !is_string($form['fingerprint'])) {
                    throw new RuntimeException('Confirm the treatment and review the return before completing it.');
                }
                unset($_SESSION['crmevent_return_forms'][$key]);
                $this->completed = CRMEventStaffReturnService::run($module, $id, $form['request'], $form['fingerprint']);
            } else {
                throw new RuntimeException('Invalid return action.');
            }
        } catch (Throwable $e) {
            LoggerManager::getLogger()->error('CRMEvent staff return failed: ' . $e->getMessage());
            $this->error = $e instanceof RuntimeException
                ? $e->getMessage()
                : 'The return could not be completed. Contact the administrator and check the SuiteCRM log.';
        }
    }

    public function display()
    {
        $module = $this->returnModule();
        $key = $module . ':' . $this->recordId;
        $recordUrl = 'index.php?module=' . rawurlencode($module) . '&action=DetailView&record=' . rawurlencode($this->recordId);
        echo '<div style="padding:15px;max-width:850px"><h2>Return tickets or package</h2>';
        if ($this->error !== '') {
            echo '<div class="error" role="alert">' . $this->h($this->error) . '</div>';
        } elseif ($this->completed !== null) {
            echo '<p role="status">Return recorded: ' . $this->h($this->completed['return_id']) . '. Amount: '
                . $this->money($this->completed['amount_cents']) . '.</p>';
            if ($this->completed['donation_id'] !== '') {
                echo '<p>CRMFund donation: ' . $this->h($this->completed['donation_id']) . '.</p>';
            }
            echo '<p>No card refund was issued by CRMEvent.</p>';
        } elseif ($this->preview !== null) {
            $token = $_SESSION['crmevent_return_forms'][$key]['token'];
            echo '<h3>Review return</h3><ul>';
            foreach ($this->preview['choices'] as $choice) {
                $selection = $this->preview['selected'][$choice['registration_id']]['ids'] ?? [];
                if (in_array($choice['seat_id'], $selection, true)) {
                    echo '<li>' . $this->h($choice['label']) . ': ' . $this->money($choice['cents']) . '</li>';
                }
            }
            echo '</ul><p>Tickets: ' . $this->money($this->preview['ticket_cents']) . '<br>Checkout fee: '
                . $this->money($this->preview['fee_cents']) . '<br><strong>Total: '
                . $this->money($this->preview['amount_cents']) . '</strong> (checkout currency)</p>';
            if ($this->preview['override']) {
                echo '<p>Eligibility override confirmed for tickets that have been checked in or whose event has started.</p>';
            }
            $wording = $this->preview['mode'] === 'donation'
                ? 'I confirm the selected amount is being donated and a CRMFund donation will be created.'
                : 'I confirm that any refund for this amount has already been completed outside CRMEvent. CRMEvent will not issue a refund.';
            if ($this->preview['reference'] !== '') {
                echo '<p>External refund reference: ' . $this->h($this->preview['reference']) . '</p>';
            }
            $this->formStart($module, $token, 'confirm');
            echo '<p><label><input type="checkbox" name="confirm_treatment" value="1" required> '
                . $this->h($wording) . '</label></p>';
            echo '<button class="button primary" type="submit">Complete return</button></form>';
        } elseif ($this->choices !== null) {
            $token = $_SESSION['crmevent_return_forms'][$key]['token'];
            echo '<p>Select donation or an externally completed refund. CRMEvent does not issue card refunds.</p>';
            $this->formStart($module, $token, 'preview');
            echo '<fieldset><legend>' . ($this->choices['package'] ? 'All remaining package tickets' : 'Select tickets') . '</legend>';
            foreach ($this->choices['choices'] as $choice) {
                echo '<label style="display:block">';
                if (!$this->choices['package']) {
                    echo '<input type="checkbox" name="tickets[]" value="' . $this->h($choice['seat_id']) . '"> ';
                }
                echo $this->h($choice['label']) . ' - ' . $this->money($choice['cents']) . '</label>';
            }
            echo '</fieldset><p><label for="return_mode">Treatment</label> <select id="return_mode" name="mode" required>'
                . '<option value="">Choose treatment</option><option value="donation">Donate to CRMFund</option>'
                . '<option value="refund">Refund already completed outside CRMEvent</option></select></p>';
            echo '<p><label for="return_reference">External refund reference (optional)</label> '
                . '<input id="return_reference" name="reference" maxlength="150"></p>';
            echo '<p><label><input type="checkbox" name="include_fee" value="1"> Include the remaining checkout fee ('
                . $this->money($this->choices['available_fee_cents']) . ')</label></p>';
            echo '<p><label><input type="checkbox" name="override" value="1"> Override the restriction for checked-in tickets or events that have started</label></p>';
            echo '<button class="button primary" type="submit">Review return</button></form>';
        }
        echo '<p><a href="' . $this->h($recordUrl) . '">Back to record</a></p></div>';
    }

    private function formStart(string $module, string $token, string $step): void
    {
        echo '<form method="post" action="index.php?module=' . $this->h($module) . '&amp;action=ReturnTickets">';
        echo '<input type="hidden" name="record" value="' . $this->h($this->recordId) . '">';
        echo '<input type="hidden" name="return_token" value="' . $this->h($token) . '">';
        echo '<input type="hidden" name="step" value="' . $this->h($step) . '">';
    }

    private function h($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    private function money(int $cents): string
    {
        return number_format($cents / 100, 2, '.', ',');
    }
}
