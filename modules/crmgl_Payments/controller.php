<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class crmgl_PaymentsController extends SugarController
{
    public function action_LicenseSettings()
    {
        $this->view = 'licensesettings';
    }
}
