<?php

define('sugarEntry', true);

$beanList = array();

require __DIR__ . '/../manifest.php';
require __DIR__ . '/../modules/crmgl_Payments/CRMGLReportInstaller.php';

function checkCrmglReport($condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

checkCrmglReport(
    !CRMGLReportInstaller::isCrmBiInstalled(),
    'CRMBI must not be reported as installed in a clean module map'
);
checkCrmglReport(
    CRMGLReportInstaller::install()['installed'] === 0,
    'CRMBI reports must be skipped when CRMBI is not installed'
);

$beanList['CRMBI'] = 'CRMBI';
checkCrmglReport(
    CRMGLReportInstaller::isCrmBiInstalled(),
    'An installed CRMBI module must be detected'
);

$reportFiles = CRMGLReportInstaller::reportFiles();
checkCrmglReport(count($reportFiles) === 3, 'Expected three packaged CRMPayments LGX reports');

$reportIds = array();
foreach ($reportFiles as $reportFile) {
    $document = new DOMDocument();
    checkCrmglReport(
        $document->load($reportFile, LIBXML_NONET),
        basename($reportFile) . ' must be valid XML'
    );
    checkCrmglReport(
        $document->documentElement->tagName === 'Report',
        basename($reportFile) . ' must have a Logi Report root'
    );
    $reportIds[] = $document->documentElement->getAttribute('ID');
    checkCrmglReport(
        strpos($document->saveXML(), 'ConnectionID="SuiteCRM"') !== false,
        basename($reportFile) . ' must use the SuiteCRM CRMBI connection'
    );
    checkCrmglReport(
        $document->documentElement->getAttribute('SavedBy') === 'CRMPayments',
        basename($reportFile) . ' must be identifiable as a managed CRMPayments report'
    );

    $xpath = new DOMXPath($document);
    foreach ($xpath->query('//DataLayer[@Type="SQL"]') as $dataLayer) {
        $sql = $dataLayer->getAttribute('Source');
        preg_match_all('/:([A-Za-z_][A-Za-z0-9_]*)/', $sql, $placeholderMatches);
        $counts = array_count_values($placeholderMatches[1] ?? array());
        foreach ($counts as $placeholder => $count) {
            checkCrmglReport(
                $count === 1,
                basename($reportFile) . ' reuses placeholder :' . $placeholder
                    . '; native PDO prepared statements require single-use placeholders'
            );
        }
    }
}

checkCrmglReport(
    in_array('CRMPaymentsActivity', $reportIds, true)
        && in_array('CRMPaymentsJournalDetail', $reportIds, true)
        && in_array('CRMPaymentsTrialBalance', $reportIds, true),
    'Payment activity, journal detail, and trial balance reports must be packaged'
);
checkCrmglReport(
    strpos(file_get_contents(__DIR__ . '/../scripts/post_install.php'), 'CRMGLReportInstaller::install()') !== false,
    'The post-install hook must call the optional CRMBI report installer'
);

$postInstallPath = '<basepath>/scripts/post_install.php';
foreach ($installdefs['post_execute'] ?? array() as $script) {
    if ($script === $postInstallPath) {
        include __DIR__ . '/../scripts/post_install.php';
    }
}
include __DIR__ . '/../scripts/post_install.php';
checkCrmglReport(function_exists('post_install'), 'SuiteCRM must be able to load the post-install hook');

echo "CRMPayments CRMBI report tests passed\n";
