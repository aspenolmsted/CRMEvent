<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class ev_RegistrationsViewDetail extends ViewDetail
{
    public function display()
    {
        require_once('modules/AOS_PDF_Templates/formLetter.php');
        $this->displayPdfPopup();

        parent::display();
    }

    private function displayPdfPopup()
    {
        global $app_strings;

        $templates = formLetter::getModuleTemplates('ev_Registrations');
        if (empty($templates)) {
            echo '<script>function showPopup(){alert('
                . json_encode($app_strings['LBL_NO_TEMPLATE'] ?? 'No PDF template is available.')
                . ');}</script>';
            return;
        }

        echo '<div id="popupDiv_ara" class="modal fade" style="display:none;"><div class="modal-dialog"><div class="modal-content">';
        echo '<div class="modal-header"><button type="button" class="close" data-dismiss="modal">x</button>';
        echo '<h4 class="modal-title">' . htmlspecialchars((string) ($app_strings['LBL_SELECT_TEMPLATE'] ?? 'Select Template'), ENT_QUOTES, 'UTF-8') . '</h4></div>';
        echo '<div class="modal-body"><form id="crmeventPdfForm" action="index.php?entryPoint=crmeventRegistrationPdf" method="post"><table class="list view table-responsive"><tbody>';

        foreach ($templates as $templateId => $templateName) {
            $safeId = htmlspecialchars((string) $templateId, ENT_QUOTES, 'UTF-8');
            $safeName = htmlspecialchars((string) $templateName, ENT_QUOTES, 'UTF-8');
            $js = "document.getElementById('crmeventPdfForm').templateID.value='" . $safeId . "';document.getElementById('crmeventPdfForm').submit();return false;";
            echo '<tr><td><a href="#" onclick="' . htmlspecialchars($js, ENT_QUOTES, 'UTF-8') . '">' . $safeName . '</a></td></tr>';
        }

        echo '</tbody></table><input type="hidden" name="templateID" value="">';
        echo '<input type="hidden" name="task" value="pdf">';
        echo '<input type="hidden" name="uid" value="' . htmlspecialchars((string) $this->bean->id, ENT_QUOTES, 'UTF-8') . '"></form></div>';
        echo '</div></div></div><script>function showPopup(task){document.getElementById("crmeventPdfForm").task.value=task;$("#popupDiv_ara").modal("show",{backdrop:"static"});}</script>';
    }
}
