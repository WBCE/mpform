<?php
/**
 * WebsiteBaker CMS module: mpForm
 * ===============================
 * This module allows you to create customised online forms, such as a feedback form with file upload and customizable email notifications. mpForm allows forms over one or more pages, loops of forms, conditionally displayed sections within a single page, and many more things.  User input for the same session_id will become a single row in the submitted table.  Since Version 1.1.0 many ajax helpers enable you to speed up the process of creating forms with this module. Since 1.2.0 forms can be imported and exported directly in the module.
 *
 * @category            page
 * @module              mpform
 * @version             1.3.44
 * @authors             Frank Heyne, NorHei(heimsath.org), Christian M. Stefan (Stefek), Martin Hecht (mrbaseman) and others
 * @copyright           (c) 2009-2013 Frank Heyne, Stefek, Norhei, 2014-2022 Martin Hecht (mrbaseman)
 * @url                 https://github.com/mrbaseman/mpform
 * @license             GNU General Public License
 * @platform            2.8.x
 * @requirements        php >= 5.3
 *
 **/
/* This file provides functions and classes for the module */

if (!function_exists('mpform_escape_string')) {
    // escapeString() exists in every supported WBCE version (1.6, 1.7)
    function mpform_escape_string($sQuery) {
        global $database;
        return $database->escapeString((string) $sQuery);
    }
}

if (!function_exists('mpform_db_is_error')) {
    // whether the last query failed: hasError() in WBCE 1.7, is_error() before
    function mpform_db_is_error() {
        global $database;
        return method_exists($database, 'hasError')
            ? $database->hasError() : $database->is_error();
    }
}

if (!function_exists('mpform_db_error')) {
    // message of the last failed query: getError() in WBCE 1.7, get_error() before
    function mpform_db_error() {
        global $database;
        return method_exists($database, 'getError')
            ? $database->getError() : $database->get_error();
    }
}

if (!function_exists('mpform_extension_blocked')) {
    /**
     * Whether files with this extension must never be uploaded: types the web
     * server may run, and the types blocked in the general settings
     * ("rename_files_on_upload", entries may be regex fragments like "ph.*?").
     */
    function mpform_extension_blocked($sExt) {
        $sExt = strtolower(trim((string) $sExt));
        if ($sExt === '') {
            return false;
        }
        if (preg_match('/^(ph(p\d*|tml?|ps|ar|t)|inc|cgi|fcgi|pl|py|rb|sh|asp|aspx'
            . '|ashx|asmx|jsp|jspx|cer|cfm|shtml|stm|config|htaccess|htpasswd)$/', $sExt)) {
            return true;
        }
        $sBlocked = defined('RENAME_FILES_ON_UPLOAD')
            ? trim((string) RENAME_FILES_ON_UPLOAD, ', ') : '';
        if ($sBlocked === '') {
            return false;
        }
        $sPattern = '/^(' . str_replace(array(',', ' ', '/'), array('|', '', '\/'), $sBlocked) . ')$/i';
        // a broken pattern in the settings blocks rather than allows
        return @preg_match($sPattern, $sExt) !== 0;
    }
}

if (!function_exists('mpform_clean_extensions')) {
    /**
     * The list of allowed extensions as stored: lower case, no duplicates,
     * nothing blocked. Blocked entries are added to $aRemoved.
     */
    function mpform_clean_extensions($sList, &$aRemoved = array()) {
        $aKeep = array();
        foreach (explode(',', strtolower((string) $sList)) as $sExt) {
            $sExt = preg_replace('/[^0-9a-z]/', '', $sExt);
            if ($sExt === '' || in_array($sExt, $aKeep, true)) {
                continue;
            }
            if (mpform_extension_blocked($sExt)) {
                $aRemoved[] = $sExt;
            } else {
                $aKeep[] = $sExt;
            }
        }
        return implode(',', $aKeep);
    }
}

if (!function_exists('mpform_format_date')) {
    /**
     * A date from the date picker (YYYY-MM-DD) as text for mails and the
     * results table: in the format of the advanced settings (strftime style,
     * e.g. "%d.%m.%Y"), without one in the date format of WBCE.
     * Returns false if the value is no valid date.
     */
    function mpform_format_date($sIso, $sFormat = '') {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $sIso, $a)
            || !checkdate((int) $a[2], (int) $a[3], (int) $a[1])) {
            return false;
        }
        $oDate = DateTime::createFromFormat('!Y-m-d', $sIso);
        $sFormat = trim((string) $sFormat);
        if ($sFormat !== '') {
            // a date has no time: drop time parts of old formats ("%H:%M")
            $sFormat = trim(preg_replace('/\s*%[HIklMpPS].*$/', '', $sFormat));
            $aMap = array('d' => 'd', 'e' => 'j', 'm' => 'm', 'Y' => 'Y', 'y' => 'y',
                'b' => 'M', 'B' => 'F', 'a' => 'D', 'A' => 'l');
            $sFormat = preg_replace_callback('/%(.)|(.)/su', function ($m) use ($aMap) {
                if (isset($m[2]) && $m[2] !== '') {
                    return '\\' . $m[2];   // literal text
                }
                return isset($aMap[$m[1]]) ? $aMap[$m[1]] : '\\' . $m[1];
            }, $sFormat);
        }
        if ($sFormat === '') {
            $sFormat = defined('DATE_FORMAT') ? DATE_FORMAT : 'Y-m-d';
        }
        return $oDate->format($sFormat);
    }
}

if (!function_exists('mpform_db_value')) {
    // first value of the first row: fetchValue() in WBCE 1.7, get_one() before
    function mpform_db_value($sQuery) {
        global $database;
        return method_exists($database, 'fetchValue')
            ? $database->fetchValue($sQuery) : $database->get_one($sQuery);
    }
}

if (!function_exists('mpform_require_own_section')) {
    /**
     * Stops unless the section is an mpForm section. modules/admin.php checks
     * the page right and that the section belongs to the page, not its module.
     */
    function mpform_require_own_section($oAdmin, $iSectionId, $iPageId = 0) {
        global $MESSAGE;
        $iSectionId = (int) $iSectionId;
        $sModule = ($iSectionId > 0)
            ? (string) mpform_db_value("SELECT `module` FROM `".TABLE_PREFIX."sections`"
                . " WHERE `section_id` = ".$iSectionId)
            : '';
        if ($sModule !== basename(dirname(__FILE__))) {
            $oAdmin->print_error($MESSAGE['PAGES_INSUFFICIENT_PERMISSIONS'],
                ((int) $iPageId > 0)
                    ? ADMIN_URL.'/pages/modify.php?page_id='.(int) $iPageId
                    : ADMIN_URL.'/pages/index.php');
            exit();
        }
    }
}

if (!function_exists('mpform_item_in_section')) {
    // whether a field ('fields') or submission ('submissions') belongs to the section
    function mpform_item_in_section($sWhat, $iId, $iSectionId) {
        $aKeys = array('fields' => 'field_id', 'submissions' => 'submission_id');
        if (!isset($aKeys[$sWhat]) || (int) $iId <= 0 || (int) $iSectionId <= 0) {
            return false;
        }
        return (string) mpform_db_value("SELECT `section_id` FROM `".TABLE_PREFIX."mod_mpform_".$sWhat."`"
            . " WHERE `".$aKeys[$sWhat]."` = ".(int) $iId) === (string) (int) $iSectionId;
    }
}
