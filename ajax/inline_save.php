<?php

/*

 Website Baker Project <http://www.websitebaker.org/>
 Copyright (C) 2004-2009, Ryan Djurovich

 Website Baker is free software; you can redistribute it and/or modify
 it under the terms of the GNU General Public License as published by
 the Free Software Foundation; either version 2 of the License, or
 (at your option) any later version.

 Website Baker is distributed in the hope that it will be useful,
 but WITHOUT ANY WARRANTY; without even the implied warranty of
 MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 GNU General Public License for more details.

 You should have received a copy of the GNU General Public License
 along with Website Baker; if not, write to the Free Software
 Foundation, Inc., 59 Temple Place, Suite 330, Boston, MA  02111-1307  USA

*/

require('../../../config.php');
require_once(WB_PATH.'/framework/class.admin.php');
require_once(WB_PATH.'/framework/functions.php');
require_once(dirname(dirname(__FILE__)).'/constants.php');
require_once(dirname(dirname(__FILE__)).'/functions.php');

// suppress to print the header, so no new FTAN will be set
$admin = new admin('Pages', 'pages_modify', false);

// a refused request answers with an error status and a message, so the
// editor restores the old title and tells why (see backend_body.js)
function mpform_inline_refuse($iStatus, $sMessage)
{
    http_response_code($iStatus);
    echo htmlspecialchars($sMessage, ENT_QUOTES);
    exit;
}

// The element id is "field:<IDKEY>" (see htt/backend_modify.htt),
// or "field:<field_id>" when IDKEYs are switched off.
// The IDKEY is bound to the session, so it also protects against CSRF.
$sElementId = (string) $admin->get_post('id');
if (strpos($sElementId, 'field:') !== 0) {
    mpform_inline_refuse(400, $MESSAGE['GENERIC_SECURITY_ACCESS']);
}
$sKey = substr($sElementId, 6);
if (method_exists($admin, 'checkIDKEY')
    && (!(defined('MPFORM_SKIP_IDKEY')&&(MPFORM_SKIP_IDKEY)))) {
    // peek only (4th parameter), so several fields can be edited in a row
    $field_id = (int) $admin->checkIDKEY($sKey, 0, '', true, 'mpform_field');
} else {
    $field_id = (int) $sKey;
}
if ($field_id <= 0) {
    // unknown or expired key, e.g. the page was open for too long
    mpform_inline_refuse(403, $MESSAGE['GENERIC_SECURITY_ACCESS']);
}

// the field must belong to a page the user is allowed to modify
$page_id = (int) mpform_db_value(
    "SELECT `page_id` FROM `".TP_MPFORM."fields` WHERE `field_id` = ".$field_id
);
if ($page_id <= 0
    || $admin->get_permission('pages_modify') == false
    || (method_exists($admin, 'get_page_permission')
        && !$admin->get_page_permission($page_id, 'admin'))) {
    mpform_inline_refuse(403, $MESSAGE['GENERIC_SECURITY_ACCESS']);
}

// sanitize new value to update; the list shows "<title> (ID: <id>)",
// so the ID part must not become part of the title
$new_value = str_replace(array("[[", "]]"), '', (string) $admin->get_post('value'));
$new_value = trim(preg_replace('/\s*\(ID: '.$field_id.'\)\s*$/', '', $new_value));
if ($new_value === '') {
    mpform_inline_refuse(400, $MESSAGE['GENERIC_FILL_IN_ALL']);
}

$database->query(
    "UPDATE `".TP_MPFORM."fields`"
        . " SET `title` = '".mpform_escape_string($new_value)."'"
        . " WHERE `field_id` = ".$field_id
);

if (mpform_db_is_error()) {
    mpform_inline_refuse(500, mpform_db_error());
}
echo htmlspecialchars($new_value, ENT_QUOTES).' (ID: '.$field_id.')';

exit;
