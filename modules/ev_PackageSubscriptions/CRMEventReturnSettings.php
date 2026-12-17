<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class CRMEventReturnSettings
{
    public static function fundId(): string
    {
        $admin = BeanFactory::getBean('Administration');
        if (!$admin || $admin->retrieveSettings('crmevent') === null) {
            throw new RuntimeException('Unable to load CRMEvent return settings.');
        }
        return html_entity_decode((string) ($admin->settings['crmevent_return_fund_id'] ?? ''), ENT_QUOTES, 'UTF-8');
    }

    public static function saveFundId(string $id): void
    {
        if ($id !== '' && !preg_match('/\A[a-zA-Z0-9-]{1,36}\z/D', $id)) {
            throw new RuntimeException('Enter a valid CRMFund fund ID.');
        }
        if ($id !== '') {
            $fund = BeanFactory::getBean('fr_Funds', $id);
            if (!$fund || empty($fund->id) || !empty($fund->deleted) || !$fund->ACLAccess('view')) {
                throw new RuntimeException('The CRMFund fund could not be found or accessed.');
            }
        }
        $admin = BeanFactory::getBean('Administration');
        if (!$admin) {
            throw new RuntimeException('Unable to access administration settings.');
        }
        $admin->saveSetting('crmevent', 'return_fund_id', $id);
        if ($admin->retrieveSettings('crmevent', true) === null
            || html_entity_decode((string) ($admin->settings['crmevent_return_fund_id'] ?? ''), ENT_QUOTES, 'UTF-8') !== $id) {
            throw new RuntimeException('Unable to save the CRMEvent return settings.');
        }
    }
}
