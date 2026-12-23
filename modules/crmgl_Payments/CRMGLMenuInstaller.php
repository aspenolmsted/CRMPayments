<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class CRMGLMenuInstaller
{
    public const GROUP_LABEL = 'LBL_GROUPTAB_CRMPAYMENTS';
    public const MODULES = array(
        'crmgl_Accounts',
        'crmgl_FiscalPeriods',
        'crmgl_Payments',
        'crmgl_JournalEntries',
    );

    public static function install(): string
    {
        $tabStructure = self::filterTabStructure(self::loadTabStructure());

        $file = 'custom/include/tabConfig.php';
        if (function_exists('create_custom_directory')) {
            $file = create_custom_directory('include/tabConfig.php');
        } else {
            $directory = dirname($file);
            if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
                throw new RuntimeException('Unable to create the SuiteCRM tab configuration directory.');
            }
        }

        $contents = "<?php\n\n"
            . "if (!class_exists('CRMGLMenuInstaller', false)) {\n"
            . "    require_once 'modules/crmgl_Payments/CRMGLMenuInstaller.php';\n"
            . "}\n"
            . "\$crmglCurrentTabStructure = \$GLOBALS['tabStructure'] ?? array();\n"
            . "\$crmglSavedTabStructure = " . var_export($tabStructure, true) . ";\n"
            . "\$GLOBALS['tabStructure'] = CRMGLMenuInstaller::filterTabStructure(array_replace(\$crmglCurrentTabStructure, \$crmglSavedTabStructure));\n";
        if (file_put_contents($file, $contents, LOCK_EX) === false) {
            throw new RuntimeException('Unable to write the CRMPayments module menu filter.');
        }

        $GLOBALS['tabStructure'] = $tabStructure;
        if (function_exists('sugar_cache_clear')) {
            sugar_cache_clear('app_strings.en_us');
        }

        return 'CRMPayments module menu filter installed with ' . count(self::MODULES) . ' modules; duplicate global tabs were removed.';
    }

    public static function filterTabStructure(array $tabStructure): array
    {
        $paymentsModules = array_flip(self::MODULES);

        foreach ($tabStructure as $label => &$group) {
            if (!is_array($group) || empty($group['modules']) || !is_array($group['modules'])) {
                continue;
            }
            $group['modules'] = array_values(array_filter(
                $group['modules'],
                static function ($module) use ($paymentsModules): bool {
                    return !isset($paymentsModules[(string) $module]);
                }
            ));
        }
        unset($group);

        $tabStructure[self::GROUP_LABEL] = array(
            'label' => self::GROUP_LABEL,
            'modules' => self::MODULES,
        );
        return $tabStructure;
    }

    private static function loadTabStructure(): array
    {
        $file = 'custom/include/tabConfig.php';
        if (is_file($file)) {
            $previous = $GLOBALS['tabStructure'] ?? array();
            include $file;
            $loaded = $GLOBALS['tabStructure'] ?? array();
            $GLOBALS['tabStructure'] = $previous;

            return is_array($loaded) ? $loaded : array();
        }

        $loaded = $GLOBALS['tabStructure'] ?? array();
        return is_array($loaded) ? $loaded : array();
    }
}
