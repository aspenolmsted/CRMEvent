<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class CRMEventReportInstaller
{
    public const REPORT_DIRECTORY = 'modules/ev_PackageSubscriptions/crmbi_reports';

    public static function isCrmBiInstalled(): bool
    {
        global $beanList;

        if (array_key_exists('CRMBI', (array) ($beanList ?? array()))) {
            return true;
        }

        return is_dir('modules/CRMBI') || is_dir('custom/modules/CRMBI');
    }

    public static function reportFiles(): array
    {
        $files = glob(self::REPORT_DIRECTORY . DIRECTORY_SEPARATOR . '*.lgx') ?: array();
        sort($files);

        return $files;
    }

    public static function install(): array
    {
        if (!self::isCrmBiInstalled()) {
            return array(
                'installed' => 0,
                'message' => 'CRMBI was not detected; CRMEvent LGX reports were not installed.',
            );
        }

        $template = BeanFactory::newBean('CRMBI');
        if (!$template) {
            return array(
                'installed' => 0,
                'message' => 'CRMBI was detected, but its report module could not be loaded.',
            );
        }

        $installed = 0;
        foreach (self::reportFiles() as $sourcePath) {
            $metadata = self::readMetadata($sourcePath);
            $report = BeanFactory::newBean('CRMBI');
            $report->retrieve_by_string_fields(array(
                'lgx_filename' => basename($sourcePath),
            ));

            if (!empty($report->id)) {
                $existingPath = $report->getReportPath();
                if (!is_file($existingPath)
                    || (self::isManagedReport($existingPath)
                        && hash_file('sha256', $existingPath) !== hash_file('sha256', $sourcePath))) {
                    self::copyReport($sourcePath, $report);
                    $installed++;
                }
                continue;
            }

            $report->name = $metadata['caption'];
            $report->description = $metadata['description'];
            $report->connection_id = 'SuiteCRM';
            $report->lgx_filename = basename($sourcePath);
            $report->assigned_user_id = (string) ($GLOBALS['current_user']->id ?? '');
            $report->save();
            try {
                self::copyReport($sourcePath, $report);
            } catch (Throwable $exception) {
                $report->mark_deleted($report->id);
                throw $exception;
            }
            $installed++;
        }

        return array(
            'installed' => $installed,
            'message' => 'CRMEvent installed ' . $installed . ' CRMBI LGX reports; existing report records were left unchanged.',
        );
    }

    private static function readMetadata(string $path): array
    {
        libxml_use_internal_errors(true);
        $document = new DOMDocument();
        $loaded = $document->load($path, LIBXML_NONET);
        $root = $document->documentElement;
        libxml_clear_errors();

        if (!$loaded || !$root || $root->tagName !== 'Report') {
            throw new RuntimeException('Invalid CRMEvent LGX report: ' . basename($path));
        }

        return array(
            'caption' => trim($root->getAttribute('Caption')) ?: pathinfo($path, PATHINFO_FILENAME),
            'description' => trim($root->getAttribute('Description')),
        );
    }

    private static function copyReport(string $sourcePath, CRMBI $report): void
    {
        $destination = $report->getReportPath();
        if ($destination === '') {
            throw new RuntimeException('CRMBI did not provide a storage path for ' . basename($sourcePath) . '.');
        }

        $directory = dirname($destination);
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('Unable to create the CRMBI report storage directory.');
        }

        if (!copy($sourcePath, $destination)) {
            throw new RuntimeException('Unable to copy CRMEvent report ' . basename($sourcePath) . ' into CRMBI.');
        }
    }

    private static function isManagedReport(string $path): bool
    {
        libxml_use_internal_errors(true);
        $document = new DOMDocument();
        $loaded = $document->load($path, LIBXML_NONET);
        $root = $document->documentElement;
        libxml_clear_errors();

        return $loaded && $root && $root->tagName === 'Report'
            && strcasecmp(trim($root->getAttribute('SavedBy')), 'CRMEvent') === 0;
    }
}
