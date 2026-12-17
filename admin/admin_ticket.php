<?php 
/**
 *
 * This file is part of HESK - PHP Help Desk Software.
 *
 * (c) Copyright Klemen Stirn. All rights reserved.
 *
 * For the full copyright and license agreement information visit
 * https://www.hesk.com/eula.php
 *
 */


define('IN_SCRIPT',1);
define('HESK_PATH','../');
define('CALENDAR',1);


/* Get all the required files and functions */
require(HESK_PATH . 'hesk_settings.inc.php');
require(HESK_PATH . 'inc/common.inc.php');
require(HESK_PATH . 'inc/admin_functions.inc.php');
hesk_load_database_functions();

hesk_session_start();
hesk_dbConnect();
hesk_isLoggedIn();

/* Check permissions for this feature */
hesk_checkPermission('can_view_tickets');
$can_del_notes		 = hesk_checkPermission('can_del_notes',0);
$can_reply			 = hesk_checkPermission('can_reply_tickets',0);
$can_delete			 = hesk_checkPermission('can_del_tickets',0);
$can_edit			 = hesk_checkPermission('can_edit_tickets',0);
$can_archive		 = hesk_checkPermission('can_add_archive',0);
$can_assign_self	 = hesk_checkPermission('can_assign_self',0);
$can_view_unassigned = hesk_checkPermission('can_view_unassigned',0);
$can_change_cat		 = hesk_checkPermission('can_change_cat',0);
$can_change_own_cat  = hesk_checkPermission('can_change_own_cat',0);
$can_ban_emails		 = hesk_checkPermission('can_ban_emails', 0);
$can_unban_emails	 = hesk_checkPermission('can_unban_emails', 0);
$can_ban_ips		 = hesk_checkPermission('can_ban_ips', 0);
$can_unban_ips		 = hesk_checkPermission('can_unban_ips', 0);
$can_resolve		 = hesk_checkPermission('can_resolve', 0);
$can_view_ass_by     = hesk_checkPermission('can_view_ass_by', 0);
$can_privacy		 = hesk_checkPermission('can_privacy',0);
$can_export          = hesk_checkPermission('can_export',0);
$can_due_date        = hesk_checkPermission('can_due_date',0);

// Get ticket ID
$trackingID = hesk_cleanID() or print_form();

// Load custom fields
require_once(HESK_PATH . 'inc/custom_fields.inc.php');

// Load statuses
require_once(HESK_PATH . 'inc/statuses.inc.php');

$_SERVER['PHP_SELF'] = 'admin_ticket.php?track='.$trackingID.'&Refresh='.mt_rand(10000,99999);

// We will need some extra functions
define('TIMER',1);
define('BACK2TOP',1);
define('ATTACHMENTS',1);
if ($hesk_settings['time_display']) {
    define('TIMEAGO',1);
}
if ($hesk_settings['staff_ticket_formatting'] == 2) {
    define('WYSIWYG',1);
    define('STYLE_CODE',1);
}

/* Get ticket info */
$res = hesk_dbQuery("SELECT `t1`.* , `t2`.name AS `repliername` FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."tickets` AS `t1` LEFT JOIN `".hesk_dbEscape($hesk_settings['db_pfix'])."users` AS `t2` ON `t1`.`replierid` = `t2`.`id` WHERE `trackid`='".hesk_dbEscape($trackingID)."' LIMIT 1");

/* Ticket found? */
if (hesk_dbNumRows($res) != 1)
{
	/* Ticket not found, perhaps it was merged with another ticket? */
	$res = hesk_dbQuery("SELECT * FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."tickets` WHERE `merged` LIKE '%#".hesk_dbEscape($trackingID)."#%' LIMIT 1");

	if (hesk_dbNumRows($res) == 1)
	{
    	/* OK, found in a merged ticket. Get info */
     	$ticket = hesk_dbFetchAssoc($res);
        hesk_process_messages( sprintf($hesklang['tme'], $trackingID, $ticket['trackid']) ,'NOREDIRECT','NOTICE');
        $trackingID = $ticket['trackid'];
	}
    else
    {
    	/* Nothing found, error out */
	    hesk_process_messages($hesklang['ticket_not_found'],'NOREDIRECT');
	    print_form();
    }
}
else
{
	/* We have a match, get ticket info */
	$ticket = hesk_dbFetchAssoc($res);
}




// Has this ticket been anonymized?
$ticket['anonymized'] = (
    $ticket['name'] == $hesklang['anon_name'] &&
    $ticket['email'] == $hesklang['anon_email'] &&
    $ticket['subject'] == $hesklang['anon_subject'] &&
    $ticket['message'] == $hesklang['anon_message'] &&
    $ticket['message_html'] == $hesklang['anon_message'] &&
    $ticket['ip'] == $hesklang['anon_IP']
    ) ? true : false;

/* Permission to view this ticket? */
if ($ticket['owner'] && $ticket['owner'] != $_SESSION['id'] && ! hesk_checkPermission('can_view_ass_others',0))
{
    // Maybe this user is allowed to view tickets he/she assigned?
    if ( ! $can_view_ass_by || $ticket['assignedby'] != $_SESSION['id'])
    {
        hesk_error($hesklang['ycvtao']);
    }
}
//echo "<pre>";print_r($ticket);exit;
if($ticket['openedby'] == $_SESSION['id']){
	$openedby = 1;
}

if (!$ticket['owner'] && ! $can_view_unassigned && $openedby != 1)
{
	//hesk_error($hesklang['ycovtay']);
	if($_SESSION['user'] == 'emp')
    {
        hesk_process_messages("Ticket Added Succesfully!","new_ticket.php",'SUCCESS');
    }
    else
    {
	    hesk_error($hesklang['ycovtay']);
    }
}

/* Set last replier name */
if ($ticket['lastreplier'])
{
	if (empty($ticket['repliername']))
	{
		$ticket['repliername'] = $hesklang['staff'];
	}
}
else
{
	$ticket['repliername'] = $ticket['name'];
}

/* Get category name and ID */
$result = hesk_dbQuery("SELECT `id`, `name` FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."categories` WHERE `id`='".intval($ticket['category'])."' LIMIT 1");

/* If this category has been deleted use the default category with ID 1 */
if (hesk_dbNumRows($result) != 1)
{
	$result = hesk_dbQuery("SELECT `id`, `name` FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."categories` WHERE `id`='1' LIMIT 1");
}

$category = hesk_dbFetchAssoc($result);

/* Is this user allowed to view tickets inside this category? */
hesk_okCategory($category['id']);

/* Delete post action */
if (isset($_GET['delete_post']) && $can_delete && hesk_token_check())
{
	$n = intval( hesk_GET('delete_post') );
    if ($n)
    {
		/* Get last reply ID, we'll need it later */
		$res = hesk_dbQuery("SELECT `id` FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."replies` WHERE `replyto`='".intval($ticket['id'])."' ORDER BY `id` DESC LIMIT 1");
        $last_reply_id = hesk_dbResult($res,0,0);

		// Was this post submitted by staff and does it have any attachments?
		$res = hesk_dbQuery("SELECT `dt`, `staffid`, `attachments` FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."replies` WHERE `id`='".intval($n)."' AND `replyto`='".intval($ticket['id'])."' LIMIT 1");
		$reply = hesk_dbFetchAssoc($res);

		// If the reply was by a staff member update the appropriate columns
		if ( $reply['staffid'] )
		{
			// Is this the only staff reply? Delete "firstreply" and "firstreplyby" columns
			if ($ticket['staffreplies'] <= 1)
			{
				$staffreplies_sql = ' , `firstreply`=NULL, `firstreplyby`=NULL, `staffreplies`=0 ';
			}
			// Are we deleting the first staff reply? Update "firstreply" and "firstreplyby" columns
			elseif ($reply['dt'] == $ticket['firstreply'] && $reply['staffid'] == $ticket['firstreplyby'])
			{
				// Get the new first reply info
				$res = hesk_dbQuery("SELECT `dt`, `staffid` FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."replies` WHERE `replyto`='".intval($ticket['id'])."' AND `id`!='".intval($n)."' AND `staffid`!=0 ORDER BY `id` ASC LIMIT 1");

				// Did we find the new first reply?
				if ( hesk_dbNumRows($res) )
				{
					$firstreply = hesk_dbFetchAssoc($res);
					$staffreplies_sql = " , `firstreply`='".hesk_dbEscape($firstreply['dt'])."', `firstreplyby`='".hesk_dbEscape($firstreply['staffid'])."', `staffreplies`=`staffreplies`-1 ";
				}
				// The count must have been wrong, update it
				else
				{
					$staffreplies_sql = ' , `firstreply`=NULL, `firstreplyby`=NULL, `staffreplies`=0 ';
				}
			}
			// OK, this is not the first and not the only staff reply, just reduce number
			else
			{
            	$staffreplies_sql = ' , `staffreplies`=`staffreplies`-1 ';
			}
		}
		else
		{
			$staffreplies_sql = '';
		}

		/* Delete any attachments to this post */
		if ( strlen($reply['attachments']) )
		{
        	$hesk_settings['server_path'] = dirname(dirname(__FILE__));

			/* List of attachments */
			$att=explode(',',substr($reply['attachments'], 0, -1));
			foreach ($att as $myatt)
			{
				list($att_id, $att_name) = explode('#', $myatt);

				/* Delete attachment files */
				$res = hesk_dbQuery("SELECT * FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."attachments` WHERE `att_id`='".intval($att_id)."' LIMIT 1");
				if (hesk_dbNumRows($res) && $file = hesk_dbFetchAssoc($res))
				{
					hesk_unlink($hesk_settings['server_path'].'/'.$hesk_settings['attach_dir'].'/'.$file['saved_name']);
				}

				/* Delete attachments info from the database */
				hesk_dbQuery("DELETE FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."attachments` WHERE `att_id`='".intval($att_id)."'");
			}
		}

		/* Delete this reply */
		hesk_dbQuery("DELETE FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."replies` WHERE `id`='".intval($n)."' AND `replyto`='".intval($ticket['id'])."'");

        /* Reply wasn't deleted */
        if (hesk_dbAffectedRows() != 1)
        {
			hesk_process_messages($hesklang['repl1'],$_SERVER['PHP_SELF']);
        }
        else
        {
			$closed_sql = '';

			/* Reply deleted. Need to update status and last replier? */
			$res = hesk_dbQuery("SELECT `dt`, `staffid` FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."replies` WHERE `replyto`='".intval($ticket['id'])."' ORDER BY `id` DESC LIMIT 1");
			if (hesk_dbNumRows($res))
			{
				$replier_id = hesk_dbResult($res,0,1);
                $last_replier = $replier_id ? 1 : 0;

				/* Change status? */
                $status_sql = '';
				if ($last_reply_id == $n)
				{
					$status = $ticket['locked'] ? 3 : ($last_replier ? 2 : 1);
                    $status_sql = " , `status`='".intval($status)."' ";

					// Update closedat and closedby columns as required
					if ($status == 3)
					{
						$closed_sql = " , `closedat`=NOW(), `closedby`=".intval($_SESSION['id'])." ";
					}
				}

				hesk_dbQuery("UPDATE `".hesk_dbEscape($hesk_settings['db_pfix'])."tickets` SET `lastchange`=NOW(), `lastreplier`='{$last_replier}', `replierid`='".intval($replier_id)."', `replies`=`replies`-1 $status_sql $closed_sql $staffreplies_sql WHERE `id`='".intval($ticket['id'])."'");
			}
			else
			{
				// Update status, closedat and closedby columns as required
				if ($ticket['locked'])
				{
					$status = 3;
					$closed_sql = " , `closedat`=NOW(), `closedby`=".intval($_SESSION['id'])." ";
				}
				else
				{
                	$status = 0;
					$closed_sql = " , `closedat`=NULL, `closedby`=NULL ";
				}

				hesk_dbQuery("UPDATE `".hesk_dbEscape($hesk_settings['db_pfix'])."tickets` SET `lastchange`=NOW(), `lastreplier`='0', `status`='$status', `replies`=0 $staffreplies_sql WHERE `id`='".intval($ticket['id'])."'");
			}

			hesk_process_messages($hesklang['repl'],$_SERVER['PHP_SELF'],'SUCCESS');
        }
    }
    else
    {
    	hesk_process_messages($hesklang['repl0'],$_SERVER['PHP_SELF']);
    }
}

/* Delete notes action */
if (isset($_GET['delnote']) && hesk_token_check())
{
	$n = intval( hesk_GET('delnote') );
    if ($n)
    {
		// Get note info
		$res = hesk_dbQuery("SELECT `who`, `attachments` FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."notes` WHERE `id`={$n}");

		if ( hesk_dbNumRows($res) )
		{
			$note = hesk_dbFetchAssoc($res);

			// Permission to delete note?
			if ($can_del_notes || $note['who'] == $_SESSION['id'])
			{
				// Delete note
				hesk_dbQuery("DELETE FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."notes` WHERE `id`='".intval($n)."'");

			    // Delete attachments
				if ( strlen($note['attachments']) )
				{
					$hesk_settings['server_path'] = dirname(dirname(__FILE__));

		            $attachments = array();

					$att=explode(',',substr($note['attachments'], 0, -1));
					foreach ($att as $myatt)
					{
						list($att_id, $att_name) = explode('#', $myatt);
						$attachments[] = intval($att_id);
					}

					if ( count($attachments) )
					{
						$res = hesk_dbQuery("SELECT * FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."attachments` WHERE `att_id` IN (".implode(',', $attachments).") ");
						while ($file = hesk_dbFetchAssoc($res))
						{
							hesk_unlink($hesk_settings['server_path'].'/'.$hesk_settings['attach_dir'].'/'.$file['saved_name']);
						}
						hesk_dbQuery("DELETE FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."attachments` WHERE `att_id` IN (".implode(',', $attachments).") ");
					}
				}
			}
		}
	}

    header('Location: admin_ticket.php?track='.$trackingID.'&Refresh='.mt_rand(10000,99999));
    exit();
}

/* Add a note action */
if (isset($_POST['notemsg']) && hesk_token_check('POST'))
{
	// Error buffer
	$hesk_error_buffer = array();

	// Get message
	$msg = hesk_input( hesk_POST('notemsg') );

	// Get attachments
    $use_legacy_attachments = hesk_POST('use-legacy-attachments', 0);
	if ($hesk_settings['attachments']['use'])
	{
		require(HESK_PATH . 'inc/posting_functions.inc.php');
		require(HESK_PATH . 'inc/attachments.inc.php');
		$attachments = array();

        if ($use_legacy_attachments) {
            for ($i = 1; $i <= $hesk_settings['attachments']['max_number']; $i++) {
                $att = hesk_uploadFile($i);
                if ($att !== false && !empty($att)) {
                    $attachments[$i] = $att;
                }
            }
        } else {
            // The user used the new drag-and-drop system.
            $temp_attachment_names = hesk_POST_array('attachments');
            foreach ($temp_attachment_names as $temp_attachment_name) {
                $temp_attachment = hesk_getTemporaryAttachment($temp_attachment_name);

                if ($temp_attachment !== null) {
                    $attachments[] = $temp_attachment;
                }
            }
        }
	}
	$myattachments='';

	// We need message and/or attachments to accept note
	if ( count($attachments) || strlen($msg) || count($hesk_error_buffer) )
	{
		// Any errors?
		if ( count($hesk_error_buffer) != 0 )
		{
			$_SESSION['note_message'] = hesk_POST('notemsg');

			// Remove any successfully uploaded attachments
			if ($hesk_settings['attachments']['use'])
			{
                if ($use_legacy_attachments) {
                    hesk_removeAttachments($attachments);
                } else {
                    $_SESSION['note_attachments'] = $attachments;
                }
			}

			$tmp = '';
			foreach ($hesk_error_buffer as $error)
			{
				$tmp .= "<li>$error</li>\n";
			}
			$hesk_error_buffer = $tmp;

			$hesk_error_buffer = $hesklang['pcer'].'<br /><br /><ul>'.$hesk_error_buffer.'</ul>';
			hesk_process_messages($hesk_error_buffer,'admin_ticket.php?track='.$ticket['trackid'].'&Refresh='.rand(10000,99999));
		}

		// Process attachments
		if ($hesk_settings['attachments']['use'] && ! empty($attachments) )
		{
            if (!$use_legacy_attachments) {
                $attachments = hesk_migrateTempAttachments($attachments, $trackingID);
            }

			foreach ($attachments as $myatt)
			{
				hesk_dbQuery("INSERT INTO `".hesk_dbEscape($hesk_settings['db_pfix'])."attachments` (`ticket_id`,`saved_name`,`real_name`,`size`,`type`) VALUES ('".hesk_dbEscape($trackingID)."','".hesk_dbEscape($myatt['saved_name'])."','".hesk_dbEscape($myatt['real_name'])."','".intval($myatt['size'])."', '1')");
				$myattachments .= hesk_dbInsertID() . '#' . $myatt['real_name'] .',';
			}
		}

		// Add note to database
		$msg = nl2br(hesk_makeURL($msg));
		hesk_dbQuery("INSERT INTO `".hesk_dbEscape($hesk_settings['db_pfix'])."notes` (`ticket`,`who`,`dt`,`message`,`attachments`) VALUES ('".intval($ticket['id'])."','".intval($_SESSION['id'])."',NOW(),'".hesk_dbEscape($msg)."','".hesk_dbEscape($myattachments)."')");

        // Update time worked
        if ($hesk_settings['time_worked'] && ($time_worked = hesk_getTime(hesk_POST('time_worked_notes'))) && $time_worked != '00:00:00')
        {
            $parts = explode(':', $ticket['time_worked']);
            $seconds = ($parts[0] * 3600) + ($parts[1] * 60) + $parts[2];

            $parts = explode(':', $time_worked);
            $seconds += ($parts[0] * 3600) + ($parts[1] * 60) + $parts[2];

            require(HESK_PATH . 'inc/reporting_functions.inc.php');
            $ticket['time_worked'] = hesk_SecondsToHHMMSS($seconds);

            hesk_dbQuery("UPDATE `".hesk_dbEscape($hesk_settings['db_pfix'])."tickets` SET `time_worked` = ADDTIME(`time_worked`,'" . hesk_dbEscape($time_worked) . "') WHERE `trackid`='" . hesk_dbEscape($trackingID) . "'");
        }

        /* Notify assigned staff that a note has been added if needed */
        if ($ticket['owner'] && $ticket['owner'] != $_SESSION['id'])
        {
			$res = hesk_dbQuery("SELECT `email` FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."users` WHERE `id`='".intval($ticket['owner'])."' AND `notify_note`='1' LIMIT 1");

			if (hesk_dbNumRows($res) == 1)
			{
				$owner = hesk_dbFetchAssoc($res);

				// 1. Generate the array with ticket info that can be used in emails
				$info = array(
				'email'			=> $ticket['email'],
				'category'		=> $ticket['category'],
				'priority'		=> $ticket['priority'],
				'owner'			=> $ticket['owner'],
				'trackid'		=> $ticket['trackid'],
				'status'		=> $ticket['status'],
				'name'			=> $_SESSION['name'],
				'subject'		=> $ticket['subject'],
				'message'		=> stripslashes($msg),
				'dt'			=> hesk_date($ticket['dt'], true),
				'lastchange'	=> hesk_date($ticket['lastchange'], true),
				'attachments'	=> $myattachments,
                'due_date'      => hesk_format_due_date($ticket['due_date']),
				'id'			=> $ticket['id'],
                'time_worked'   => $ticket['time_worked'],
                'last_reply_by' => $ticket['repliername'],
				);

				// 2. Add custom fields to the array
				foreach ($hesk_settings['custom_fields'] as $k => $v)
				{   if( $v['name'] == "Predictive index completed"){   continue;  }
					$info[$k] = $v['use'] ? $ticket[$k] : '';
				}

                // 3. Add HTML message to the array
                $info['message_html'] = $info['message'];

                // 4. Make sure all values are properly formatted for email
				$ticket = hesk_ticketToPlain($info, 1, 0);

				/* Get email functions */
				require(HESK_PATH . 'inc/email_functions.inc.php');

				/* Format email subject and message for staff */
				$subject = hesk_getEmailSubject('new_note',$ticket);
				list($message, $html_message) = hesk_getEmailMessage('new_note',$ticket,1);

				/* Send email to staff */
				hesk_mail($owner['email'], $subject, $message, $html_message);
			}
        }
	}

	header('Location: admin_ticket.php?track='.$trackingID.'&Refresh='.mt_rand(10000,99999));
	exit();
}

/* Update time worked */
if ($hesk_settings['time_worked'] && ($can_reply || $can_edit) && isset($_POST['h']) && isset($_POST['m']) && isset($_POST['s']) && hesk_token_check('POST'))
{
	$h = intval( hesk_POST('h') );
	$m = intval( hesk_POST('m') );
	$s = intval( hesk_POST('s') );

	/* Get time worked in proper format */
    $time_worked = hesk_getTime($h . ':' . $m . ':' . $s);

	/* Update database */
    $revision = sprintf($hesklang['thist14'],hesk_date(),$time_worked,addslashes($_SESSION['name']).' ('.$_SESSION['user'].')');
	hesk_dbQuery("UPDATE `".hesk_dbEscape($hesk_settings['db_pfix'])."tickets` SET `time_worked`='" . hesk_dbEscape($time_worked) . "', `history`=CONCAT(`history`,'" . hesk_dbEscape($revision) . "') WHERE `trackid`='" . hesk_dbEscape($trackingID) . "'");

	/* Show ticket */
	hesk_process_messages($hesklang['twu'],'admin_ticket.php?track='.$trackingID.'&Refresh='.mt_rand(10000,99999),'SUCCESS');
}

/* Update due date */
if (isset($_POST['action']) && $_POST['action'] == 'due_date' && hesk_token_check('POST')) {

    // Check permission
    if ( ! $can_due_date) {
        hesk_process_messages($hesklang['can_due_date_e'],'admin_ticket.php?track='.$trackingID.'&Refresh='.mt_rand(10000,99999),'ERROR');
    }

    $new_due_date = hesk_POST('new-due-date');
    $sql_overdue_email = '';

    if ($new_due_date == '') {
        $formatted_date = false;
        $revision = sprintf($hesklang['thist20'], hesk_date(), addslashes($_SESSION['name']).' ('.$_SESSION['user'].')');
    } else {
        $date = hesk_datepicker_get_date($new_due_date);
        if ($date === false) {
            hesk_process_messages($hesklang['invalid_due_date'], 'admin_ticket.php?track='.$trackingID.'&Refresh='.mt_rand(10000,99999));
        }

        $formatted_date = $date->format('Y-m-d');
        $revision = sprintf($hesklang['thist19'], hesk_date(), $formatted_date, addslashes($_SESSION['name']).' ('.$_SESSION['user'].')');

        // If this is a future date, we'll reset the
        $current_date = new DateTime();
        if ($date > $current_date)
        {
            $sql_overdue_email = '`overdue_email_sent`=0,';
        }
    }

    hesk_dbQuery("UPDATE `".hesk_dbEscape($hesk_settings['db_pfix'])."tickets` SET `due_date` = " . ($formatted_date === false ? 'NULL' : "'".hesk_dbEscape($formatted_date)."'") . ", {$sql_overdue_email} `history`=CONCAT(`history`,'" . hesk_dbEscape($revision) . "') WHERE `trackid`='" . hesk_dbEscape($trackingID) . "' AND (`due_date` IS " . ($formatted_date === false ? 'NOT NULL' : "NULL OR `due_date` != '".hesk_dbEscape($formatted_date)."'") . ")");

    /* Show ticket */
    hesk_process_messages($hesklang['due_date_updated'],'admin_ticket.php?track='.$trackingID.'&Refresh='.mt_rand(10000,99999),'SUCCESS');
}

/* Delete attachment action */
if (isset($_GET['delatt']) && hesk_token_check())
{
	if ( ! $can_delete || ! $can_edit)
    {
		hesk_process_messages($hesklang['no_permission'],'admin_ticket.php?track='.$trackingID.'&Refresh='.mt_rand(10000,99999));
    }

	$att_id = intval( hesk_GET('delatt') ) or hesk_error($hesklang['inv_att_id']);

	$reply = intval( hesk_GET('reply', 0) );
	if ($reply < 1)
	{
		$reply = 0;
	}

	$note = intval( hesk_GET('note', 0) );
	if ($note < 1)
	{
		$note = 0;
	}

	/* Get attachment info */
	$res = hesk_dbQuery("SELECT * FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."attachments` WHERE `att_id`='".intval($att_id)."' LIMIT 1");
	if (hesk_dbNumRows($res) != 1)
	{
		hesk_process_messages($hesklang['id_not_valid'].' (att_id)','admin_ticket.php?track='.$trackingID.'&Refresh='.mt_rand(10000,99999));
	}
	$att = hesk_dbFetchAssoc($res);

	/* Is ticket ID valid for this attachment? */
	if ($att['ticket_id'] != $trackingID)
	{
		hesk_process_messages($hesklang['trackID_not_found'],'admin_ticket.php?track='.$trackingID.'&Refresh='.mt_rand(10000,99999));
	}

	/* Delete file from server */
	hesk_unlink(HESK_PATH.$hesk_settings['attach_dir'].'/'.$att['saved_name']);

	/* Delete attachment from database */
	hesk_dbQuery("DELETE FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."attachments` WHERE `att_id`='".intval($att_id)."'");

	/* Update ticket or reply in the database */
    $revision = sprintf($hesklang['thist12'],hesk_date(),$att['real_name'],addslashes($_SESSION['name']).' ('.$_SESSION['user'].')');
	if ($reply)
	{
		hesk_dbQuery("UPDATE `".hesk_dbEscape($hesk_settings['db_pfix'])."replies` SET `attachments`=REPLACE(`attachments`,'".hesk_dbEscape($att_id.'#'.$att['real_name']).",','') WHERE `id`='".intval($reply)."'");
		hesk_dbQuery("UPDATE `".hesk_dbEscape($hesk_settings['db_pfix'])."tickets` SET `history`=CONCAT(`history`,'".hesk_dbEscape($revision)."') WHERE `id`='".intval($ticket['id'])."'");
	}
	elseif ($note)
	{
		hesk_dbQuery("UPDATE `".hesk_dbEscape($hesk_settings['db_pfix'])."notes` SET `attachments`=REPLACE(`attachments`,'".hesk_dbEscape($att_id.'#'.$att['real_name']).",','') WHERE `id`={$note}");
	}
	else
	{
		hesk_dbQuery("UPDATE `".hesk_dbEscape($hesk_settings['db_pfix'])."tickets` SET `attachments`=REPLACE(`attachments`,'".hesk_dbEscape($att_id.'#'.$att['real_name']).",',''), `history`=CONCAT(`history`,'".hesk_dbEscape($revision)."') WHERE `id`='".intval($ticket['id'])."'");
	}

	hesk_process_messages($hesklang['kb_att_rem'],'admin_ticket.php?track='.$trackingID.'&Refresh='.mt_rand(10000,99999),'SUCCESS');
}

/* Print header */
require_once(HESK_PATH . 'inc/header.inc.php');

/* List of categories */
if ($can_change_cat)
{
    $result = hesk_dbQuery("SELECT `id`,`name` FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."categories` ORDER BY `cat_order` ASC");
}
else
{
    $result = hesk_dbQuery("SELECT `id`,`name` FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."categories` WHERE ".hesk_myCategories('id')." ORDER BY `cat_order` ASC");
}
$categories_options='';
while ($row=hesk_dbFetchAssoc($result))
{
    $categories_options.='<option value="'.$row['id'].'" '.($row['id'] == $ticket['category'] ? 'selected' : '').'>'.$row['name'].'</option>';
}

/* List of users */
$admins = array();

//echo "<pre>";
//print_r($_SESSION);exit;
$exp = explode(",",$_SESSION['dealerships']);
	
$impl = implode("','",$exp);
$new_impl =  "'".$impl."'";
$final_impl = str_replace("_"," ",$new_impl);
//echo $_SESSION['usertype'];
if($_SESSION['usertype'] == "director of purchase" )
{ //echo 1;exit;
	$result = hesk_dbQuery("SELECT `id`,`name`,`isadmin`,`categories`,`heskprivileges`,`dealerships` FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."users` where `activated` != 1 and `usertype` IN ('president','general manager','chairman','group vice president','director of purchase') ORDER BY `name` ASC");
}
elseif($_SESSION['usertype'] == "regional hr")
{ //echo 'inhR';exit;
	$likes = '';
	$expl = explode(",",$new_impl);
	for($i=0;$i<count($expl);$i++){
		if($i <count($expl) - 1){
			$likes .= "LIKE '%".trim($expl[$i],'\'"')."%' OR `dealerships` ";
		}else{
			$likes .= "LIKE '%".trim($expl[$i],'\'"')."%' ";
		}	
	}
	
	$result = hesk_dbQuery("SELECT `id`,`name`,`isadmin`,`categories`,`heskprivileges` FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."users` where `activated` != 1 and `usertype` IN ('president','general manager','chairman','regional vice president','group vice president') AND (`dealerships` ".$likes." OR `usertype` IN ('president','chairman','group vice president') OR `isadmin` = 1) ORDER BY `name` ASC");
}
elseif($_SESSION['usertype'] == "general manager")
{  //echo 2;exit;
	$result = hesk_dbQuery("SELECT `id`,`name`,`isadmin`,`categories`,`heskprivileges` FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."users` where `activated` != 1 and `usertype` IN ('Regional HR','regional hr','director of purchase','regional vice president','Regional Vice President') ORDER BY `name` ASC");
}
elseif($_SESSION['usertype'] == "Group Vice President" || $_SESSION['usertype'] == "group vice president" || $_SESSION['usertype'] == "president" || $_SESSION['usertype'] == "chairman")
{  //echo 3;exit;
	$result = hesk_dbQuery("SELECT `id`,`name`,`isadmin`,`categories`,`heskprivileges` FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."users` where `activated` != 1 and `usertype` IN ('Regional HR','regional hr','chairman','president','director of purchase','regional vice president','Regional Vice President') ORDER BY `name` ASC");
}
elseif($_SESSION['usertype'] == "regional vice president" || $_SESSION['usertype'] == "Regional Vice President")
{  //echo 4;exit;
	$result = hesk_dbQuery("SELECT `id`,`name`,`isadmin`,`categories`,`heskprivileges` FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."users` where `activated` != 1 and `usertype` IN ('Regional HR','regional hr','director of purchase') ORDER BY `name` ASC");
}
else
{  //echo 5;exit;
	$result = hesk_dbQuery("SELECT `id`,`name`,`isadmin`,`categories`,`heskprivileges` FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."users` where `activated` != 1  ORDER BY `name` ASC");
}


while ($row=hesk_dbFetchAssoc($result))
{
	/* Is this an administrator? */
	if ($row['isadmin'])
    {
	    $admins[$row['id']]=$row['name'];
	    continue;
    }

	/* Not admin, is user allowed to view tickets? */
	if (strpos($row['heskprivileges'], 'can_view_tickets') !== false)
	{
		/* Is user allowed to access this category? */
		$cat=substr($row['categories'], 0);
		$row['categories']=explode(',',$cat);
		if (in_array($ticket['category'],$row['categories']))
		{
			$admins[$row['id']]=$row['name'];
			continue;
		}
	}
}
//print_r($admins);exit;
/* Get replies */
if ($ticket['replies'])
{
	$reply = '';
	$result = hesk_dbQuery("SELECT * FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."replies` WHERE `replyto`='".intval($ticket['id'])."' ORDER BY `id` " . ($hesk_settings['new_top'] ? 'DESC' : 'ASC') );
}
else
{
	$reply = false;
}

// Demo mode
if ( defined('HESK_DEMO') )
{
	$ticket['email'] = 'hidden@demo.com';
	$ticket['ip']	 = '127.0.0.1';
}

/* Print admin navigation */
require_once(HESK_PATH . 'inc/show_admin_nav.inc.php');

/* This will handle error, success and notice messages */
hesk_handle_messages();


   



// Prepare special custom fields
foreach ($hesk_settings['custom_fields'] as $k=>$v)
{   if( $v['name'] == "Predictive index completed"){   continue;  }
	if ($v['use'] && hesk_is_custom_field_in_category($k, $ticket['category']) )
	{
		switch ($v['type'])
		{
			case 'date':
				$ticket[$k] = hesk_custom_date_display_format($ticket[$k], $v['value']['date_format']);
				break;
		}
	}
   
}


/* Do we need or have any canned responses? */
$can_options = hesk_printCanned();

$options = array(
    0 => '<option value="0" '.($ticket['priority'] == 0 ? 'selected' : '').'>'.$hesklang['critical'].'</option>',
    1 => '<option value="1" '.($ticket['priority'] == 1 ? 'selected' : '').'>'.$hesklang['high'].'</option>',
    2 => '<option value="2" '.($ticket['priority'] == 2 ? 'selected' : '').'>'.$hesklang['medium'].'</option>',
    3 => '<option value="3" '.($ticket['priority'] == 3 ? 'selected' : '').'>'.$hesklang['low'].'</option>'
);  
?>
 <!-- <div class="notification red"> 
  <b>Note:</b> Deanna is on vacation from June 20 – July 7, 2025. She will not approve any requests until she returns.
</div> -->
<div class="main__content ticket">
    <div class="ticket__body" <?php echo ($hesk_settings['limit_width'] ? 'style="max-width:'.$hesk_settings['limit_width'].'px"' : ''); ?>>

        <?php if ($hesk_settings['new_top'] && $ticket['replies']): ?>
        <!-- START new replies on top subject line -->
        <article class="ticket__body_block original-message" style="padding-bottom: 0px; margin-bottom: 16px; min-height: 48px; border-radius: 2px; box-shadow: 0 2px 8px 0 rgba(38, 40, 42, 0.1);">
            <div style="display:flex; justify-content: space-between; flex-wrap: wrap;">
            <h3>
                <?php  if ($ticket['archive']): ?>
                    <div class="tooltype right out-close">
                        <svg class="icon icon-tag">
                            <use xlink:href="<?php echo HESK_PATH; ?>img/sprite.svg#icon-tag"></use>
                        </svg>
                        <div class="tooltype__content">
                            <div class="tooltype__wrapper">
                                <?php echo $hesklang['archived']; ?>
                            </div>
                        </div>
                    </div>
                <?php
                endif; 
                if ($ticket['locked']):
                ?>
                    <div class="tooltype right out-close">
                        <svg class="icon icon-lock">
                            <use xlink:href="<?php echo HESK_PATH; ?>img/sprite.svg#icon-lock"></use>
                        </svg>
                        <div class="tooltype__content">
                            <div class="tooltype__wrapper">
                                <?php echo $hesklang['loc'].' - '.$hesklang['isloc']; ?>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
                <?php echo $ticket['subject']; ?>
            </h3>
            <div class="note__link">
                <a href="javascript:" onclick="hesk_toggleLayerDisplay('notesDivTop')">
                    <svg class="icon icon-note">
                        <use xlink:href="<?php echo HESK_PATH; ?>img/sprite.svg#icon-note"></use>
                    </svg>&nbsp;&nbsp;
                    <?php echo $hesklang['addnote']; ?>
                </a>
            </div>
            </div>

            <?php
            $res = hesk_dbQuery("SELECT t1.*, t2.`name` FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."notes` AS t1 LEFT JOIN `".hesk_dbEscape($hesk_settings['db_pfix'])."users` AS t2 ON t1.`who` = t2.`id` WHERE `ticket`='".intval($ticket['id'])."' ORDER BY t1.`id` " . ($hesk_settings['new_top'] ? 'DESC' : 'ASC') );
            ?>
            <div class="block--notes" <?php echo hesk_dbNumRows($res) ? 'style="padding-bottom: 15px"' : ''; ?>>
                <?php
                while ($note = hesk_dbFetchAssoc($res)) {
                    ?>
                    <div class="note">
                        <div class="note__head">
                            <div class="name">
                                <?php echo $hesklang['noteby']; ?>
                                <b><?php echo ($note['name'] ? $note['name'] : $hesklang['e_udel']); ?></b>
                                &raquo;
                                <time class="timeago tooltip" datetime="<?php echo date("c", strtotime($note['dt'])) ; ?>" title="<?php echo hesk_date($note['dt'], true); ?>"><?php echo hesk_date($note['dt'], true); ?></time>
                            </div>
                            <?php
                            if ($can_del_notes || $note['who'] == $_SESSION['id'])
                            {
                            ?>
                            <div class="actions">
                                <a class="tooltip" href="edit_note.php?track=<?php echo $trackingID; ?>&amp;Refresh=<?php echo mt_rand(10000,99999); ?>&amp;note=<?php echo $note['id']; ?>&amp;token=<?php hesk_token_echo(); ?>" title="<?php echo $hesklang['ednote']; ?>">
                                    <svg class="icon icon-edit-ticket">
                                        <use xlink:href="<?php echo HESK_PATH; ?>img/sprite.svg#icon-edit-ticket"></use>
                                    </svg>
                                </a>
                                <a class="tooltip" href="admin_ticket.php?track=<?php echo $trackingID; ?>&amp;Refresh=<?php echo mt_rand(10000,99999); ?>&amp;delnote=<?php echo $note['id']; ?>&amp;token=<?php hesk_token_echo(); ?>" onclick="return hesk_confirmExecute('<?php echo hesk_makeJsString($hesklang['delnote']).'?'; ?>');" title="<?php echo $hesklang['delnote']; ?>">
                                    <svg class="icon icon-delete">
                                        <use xlink:href="<?php echo HESK_PATH; ?>img/sprite.svg#icon-delete"></use>
                                    </svg>
                                </a>
                            </div>
                            <?php } ?>
                        </div>
                        <div class="note__description">
                            <p><?php echo $note['message']; ?></p>
                        </div>
                        <div class="note__attachments">
                            <?php
                            // Attachments
                            if ( $hesk_settings['attachments']['use'] && strlen($note['attachments']) )
                            {
                                echo strlen($note['message']) ? '<br>' : '';

                                $att = explode(',', substr($note['attachments'], 0, -1) );
                                $num = count($att);
                                foreach ($att as $myatt)
                                {
                                    list($att_id, $att_name) = explode('#', $myatt);

                                    // Can edit and delete note (attachments)?
                                    if ($can_del_notes || $note['who'] == $_SESSION['id'])
                                    {
                                        // If this is the last attachment and no message, show "delete ticket" link
                                        if ($num == 1 && strlen($note['message']) == 0)
                                        {
                                            echo '<a class="tooltip" data-ztt_vertical_offset="0" style="margin-right: 8px;" href="admin_ticket.php?delnote='.$note['id'].'&amp;track='.$trackingID.'&amp;Refresh='.mt_rand(10000,99999).'&amp;token='.hesk_token_echo(0).'" onclick="return hesk_confirmExecute(\''.hesk_makeJsString($hesklang['pda']).'\');" title="'.$hesklang['dela'].'">
                                                    <svg class="icon icon-delete" style="text-decoration: none; vertical-align: text-bottom;">
                                                        <use xlink:href="'. HESK_PATH .'img/sprite.svg#icon-delete"></use>
                                                    </svg>
                                                </a> &raquo;';
                                        }
                                        // Show "delete attachment" link
                                        else
                                        {
                                            echo '<a class="tooltip" data-ztt_vertical_offset="0" style="margin-right: 8px;" href="admin_ticket.php?delatt='.$att_id.'&amp;note='.$note['id'].'&amp;track='.$trackingID.'&amp;Refresh='.mt_rand(10000,99999).'&amp;token='.hesk_token_echo(0).'" onclick="return hesk_confirmExecute(\''.hesk_makeJsString($hesklang['pda']).'\');" title="'.$hesklang['dela'].'">
                                                    <svg class="icon icon-delete" style="vertical-align: text-bottom;">
                                                        <use xlink:href="'. HESK_PATH .'img/sprite.svg#icon-delete"></use>
                                                    </svg>
                                                </a> &raquo;';
                                        }
                                    }

                                    echo '
				<a href="../download_attachment.php?att_id='.$att_id.'&amp;track='.$trackingID.'" title="'.$hesklang['dnl'].' '.$att_name.'">
				    <svg class="icon icon-attach" style="vertical-align: text-bottom;">
                        <use xlink:href="'. HESK_PATH .'img/sprite.svg#icon-attach"></use>
                    </svg>
                </a>
				<a class="underline" href="../download_attachment.php?att_id='.$att_id.'&amp;track='.$trackingID.'" title="'.$hesklang['dnl'].' '.$att_name.'">'.$att_name.'</a><br>
				';
                                }
                            }
                            ?>
                        </div>
                    </div>
                    <?php
                }
                ?>
                <div id="notesDivTop" style="display:<?php echo isset($_SESSION['note_message']) ? 'block' : 'none'; ?>; margin-top: 20px; padding-bottom: 15px;">
                    <form id="notesformTop" method="post" action="admin_ticket.php" class="form" enctype="multipart/form-data">
                        <i><?php echo $hesklang['nhid']; ?></i><br>
                        <textarea class="form-control" name="notemsg" rows="6" cols="60" style="height: auto; resize: vertical; transition: none;"><?php echo isset($_SESSION['note_message']) ? stripslashes(hesk_input($_SESSION['note_message'])) : ''; ?></textarea>
                        <?php
                        // attachments
                        if ($hesk_settings['attachments']['use'])
                        {
                        ?>
                        <div class="attachments">
                            <div class="block--attach">
                                <svg class="icon icon-attach">
                                    <use xlink:href="<?php echo HESK_PATH; ?>img/sprite.svg#icon-attach"></use>
                                </svg>
                                <div>
                                    <?php echo $hesklang['attachments'] . ':<br>'; ?>
                                </div>
                            </div>
                            <?php
                            require_once(HESK_PATH . 'inc/attachments.inc.php');
                            build_dropzone_markup(true, 'notesFiledropTop');
                            display_dropzone_field(HESK_PATH . 'upload_attachment.php', true, 'notesFiledropTop');
                            dropzone_display_existing_files(hesk_SESSION_array('note_attachments'), 'notesFiledropTop');
                            ?>
                        </div>
                        <?php
                        }
                        ?>
                        <button type="submit" class="btn btn-full">
                            <?php echo $hesklang['sub_note']; ?>
                        </button>
                        <input type="hidden" name="track" value="<?php echo $trackingID; ?>">
                        <input type="hidden" id="time_worked_notesTop" name="time_worked_notes" value="">
                        <input type="hidden" name="token" value="<?php hesk_token_echo(); ?>">
                    </form>
                </div>
            </div>

        </article>
        <!-- END new replies on top subject line -->
        <?php endif; ?>

        <?php
        /* Reply form on top? */
        if ($can_reply && $hesk_settings['reply_top'] == 1)
        {
            hesk_printReplyForm();
        }

        if ($hesk_settings['new_top'])
        {
            $i = hesk_printTicketReplies() ? 0 : 1;
        }
        else
        {
            $i = 1;
        }
        ?>
        <article class="ticket__body_block original-message">
            <?php if ( ! $hesk_settings['new_top'] || ($hesk_settings['new_top'] && ! $ticket['replies'])): ?>
            <h3>
                <?php if ($ticket['archive']): ?>
                    <div class="tooltype right out-close">
                        <svg class="icon icon-tag">
                            <use xlink:href="<?php echo HESK_PATH; ?>img/sprite.svg#icon-tag"></use>
                        </svg>
                        <div class="tooltype__content">
                            <div class="tooltype__wrapper">
                                <?php echo $hesklang['archived']; ?>
                            </div>
                        </div>
                    </div>
                <?php
                endif;
                if ($ticket['locked']):
                ?>
                    <div class="tooltype right out-close">
                        <svg class="icon icon-lock">
                            <use xlink:href="<?php echo HESK_PATH; ?>img/sprite.svg#icon-lock"></use>
                        </svg>
                        <div class="tooltype__content">
                            <div class="tooltype__wrapper">
                                <?php echo $hesklang['loc'].' - '.$hesklang['isloc']; ?>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
                <?php echo $ticket['subject']; ?>
            </h3>
            <?php endif; ?>
            
            <div class="block--head">
                <div class="contact">
                    <span><?php echo $hesklang['contact']; ?>:</span>
                    <div class="dropdown left out-close">
                        <label>
                            <span><?php echo $ticket['name']; ?></span>
                            <svg class="icon icon-chevron-down">
                                <use xlink:href="<?php echo HESK_PATH; ?>img/sprite.svg#icon-chevron-down"></use>
                            </svg>
                        </label>
                        <ul class="dropdown-list">
                            <?php
                            if ($ticket['email'] != '')
                            {
                                ?>
                                <li class="noclose">
                                    <span class="title"><?php echo $hesklang['email']; ?>:</span>
                                    <span class="value"><a href="mailto:<?php echo $ticket['email']; ?>"><?php echo $ticket['email']; ?></a></span>
                                </li>
                                <?php
                            }
                            ?>
                            <li class="noclose">
                                <span class="title"><?php echo $hesklang['ip']; ?>:</span>
                                <span class="value">
                                    <?php
                                    if ($ticket['ip'] == '' || $ticket['ip'] == 'Unknown' || $ticket['ip'] == $hesklang['unknown']) {
                                        echo $hesklang['unknown'];
                                    } else {
                                    ?>
                                        <a href="../ip_whois.php?ip=<?php echo urlencode($ticket['ip']); ?>"><?php echo $ticket['ip']; ?></a>
                                    <?php } ?>
                                </span>
                            </li>
                            <li class="separator"></li>
                            <?php
                            if ($ticket['email'] != '' && $can_ban_emails) {
                                echo '<li>';
                                if ( $email_id = hesk_isBannedEmail($ticket['email']) ) {
                                    if ($can_unban_emails) {
                                        echo '
                                            <svg class="icon icon-eye-close">
                                                <use xlink:href="../img/sprite.svg#icon-eye-close"></use>
                                            </svg>
                                            <a href="banned_emails.php?a=unban&amp;track='.$trackingID.'&amp;id='.intval($email_id).'&amp;token='.hesk_token_echo(0).'">'.$hesklang['unban_email'].'</a>
                                        ';
                                    } else {
                                        echo $hesklang['eisban'];
                                    }
                                } else {
                                    echo '
                                        <svg class="icon icon-eye-open">
                                            <use xlink:href="../img/sprite.svg#icon-eye-open"></use>
                                        </svg>
                                        <a href="banned_emails.php?a=ban&amp;track='.$trackingID.'&amp;email='.urlencode($ticket['email']).'&amp;token='.hesk_token_echo(0).'">'.$hesklang['savebanemail'].'</a>
                                    ';
                                }
                                echo '</li>';
                            }

                            // Format IP for lookup
                            if ($ticket['ip'] != '' && $ticket['ip'] != 'Unknown' && $ticket['ip'] != $hesklang['unknown']) {
                                echo '<li>';
                                if ($can_ban_ips) {
                                    if ( $ip_id = hesk_isBannedIP($ticket['ip']) ) {
                                        if ($can_unban_ips) {
                                            echo '
                                                <svg class="icon icon-eye-close">
                                                    <use xlink:href="../img/sprite.svg#icon-eye-close"></use>
                                                </svg>
                                                <a href="banned_ips.php?a=unban&amp;track='.$trackingID.'&amp;id='.intval($ip_id).'&amp;token='.hesk_token_echo(0).'">'.$hesklang['unban_ip'].'</a>
                                            ';
                                        } else {
                                            echo $hesklang['ipisban'];
                                        }
                                    } else {
                                        echo '
                                            <svg class="icon icon-eye-open">
                                                <use xlink:href="../img/sprite.svg#icon-eye-open"></use>
                                            </svg>
                                            <a href="banned_ips.php?a=ban&amp;track='.$trackingID.'&amp;ip='.urlencode($ticket['ip']).'&amp;token='.hesk_token_echo(0).'">'.$hesklang['savebanip'].'</a>
                                        ';
                                    }
                                }
                                echo '</li>';
                            }
                            ?>
                        </ul>
                    </div>
                </div>
                <time class="timeago tooltip" datetime="<?php echo date("c", strtotime($ticket['dt'])) ; ?>" title="<?php echo hesk_date($ticket['dt'], true); ?>"><?php echo hesk_date($ticket['dt'], true); ?></time>
            </div>
            
            <?php
            foreach ($hesk_settings['custom_fields'] as $k=>$v)
            {   if( $v['name'] == "Predictive index completed"){   continue;  }
                
                if ($k == 'custom22' && $ticket['category'] == 6) {
                    echo '
					<div>
                        <span class="custom-field-title">Current Pay Plan:</span>
                        <span>'.$ticket['custom43'].'</span>
					</div>';
                    
                    echo '
					<div>
                        <span class="custom-field-title">Proposed Pay Plan:</span>
                        <span>'.$ticket['custom22'].'</span>
					</div>';
                    continue;
                }
                
                if ($v['use'] && $v['place']==0 && hesk_is_custom_field_in_category($k, $ticket['category']) )
                {

                    switch ($v['type'])
                    {
                        case 'email':
                            $ticket[$k] = '<a href="mailto:'.$ticket[$k].'">'.$ticket[$k].'</a>';
                            break;
                    }

                    echo '
					<div>
                        <span class="custom-field-title">'.$v['name:'].'</span>
                        <span>'.$ticket[$k].'</span>
					</div>';
					if($v['name'] == "Replacement Equipment"){
						$res = hesk_dbQuery("SELECT * FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."custom_attachments` WHERE `ticket_track_id`='".$_GET['track']."' and `field_id`='ReplacementEquipment' ");
						$row = hesk_dbFetchAssoc($res);
						if($row['real_name'] != ''){
						echo "<a href='download.php?filename=".$row['saved_name']."'>Attachment</a>";
						}
					}
					
					if($v['name'] == "Revenue Generating"){
						$res = hesk_dbQuery("SELECT * FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."custom_attachments` WHERE `ticket_track_id`='".$_GET['track']."' and `field_id`='RevenueGenerating' ");
						$row = hesk_dbFetchAssoc($res);
						if($row['real_name'] != ''){
						echo "<a href='download.php?filename=".$row['saved_name']."'>Attachment</a>";
						}
					}
					
					if($v['name'] == "If recommended for lease rather than purchase"){
						$res = hesk_dbQuery("SELECT * FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."custom_attachments` WHERE `ticket_track_id`='".$_GET['track']."' and `field_id`='Ifrecommendedforleaseratherthanpurchase' ");
						$row = hesk_dbFetchAssoc($res);
						if($row['real_name'] != ''){
						echo "<a href='download.php?filename=".$row['saved_name']."'>Attachment</a>";
						}
					}
                }
            }
            
         /*   if($ticket['category'] == 4){

                echo '<div>
                        <span class="custom-field-title">First Tag</span>
                        <span>'.$ticket['first_tag'].'</span>
					</div>';

                echo '<div>
                    <span class="custom-field-title">Second Tag</span>
                    <span>'.$ticket['second_tag'].'</span>
                </div>';
                
            }*/
           
           
            if($ticket['category'] == 8){

                //$reason_code=array("1"=>"New employee","2"=>"Title change","3"=>"Lost / Damaged");
  // print_r($ticket);

				
				 echo '<div>
                        <span class="custom-field-title">Dealership</span>
                        <span>'.$ticket['custom1'].'</span>
					</div>';
				
				 echo '<div>
                        <span class="custom-field-title">Department</span>
                        <span>'.$ticket['custom2'].'</span>
					</div>';
                echo '<div>
                        <span class="custom-field-title">First Name</span>
                        <span>'.$ticket['first_name'].'</span>
					</div>';

                echo '<div>
                    <span class="custom-field-title">Last Name</span>
                    <span>'.$ticket['last_name'].'</span>
                </div>';

                echo '<div>
                        <span class="custom-field-title">Title</span>
                        <span>'.$ticket['title'].'</span>
					</div>';

                echo '<div>
                    <span class="custom-field-title">Reason Code</span>
                    <span>'.$ticket['reason_code'].'</span>
                </div>';
                
            }
           
            if (in_array(intval($ticket['category']), array(9, 10)))
            {
                ?>
                <div class="no-print" style="margin-bottom: 15px; display: flex; justify-content: flex-end; gap: 10px;">
                    <button type="button" class="btn btn--blue-border" onclick="printCreditApp();" style="display: inline-flex; align-items: center; gap: 8px;">
                        <svg class="icon icon-print" style="width: 16px; height: 16px;">
                            <use xlink:href="../img/sprite.svg#icon-print"></use>
                        </svg>
                        Print Credit Application
                    </button>
                </div>
                <script>
                function printCreditApp() {
                    var content = document.getElementById('credit-app-content');
                    if (!content) {
                        window.print();
                        return;
                    }
                    var printIframe = document.getElementById('printCreditAppFrame');
                    if (!printIframe) {
                        printIframe = document.createElement('iframe');
                        printIframe.id = 'printCreditAppFrame';
                        printIframe.style.position = 'fixed';
                        printIframe.style.right = '0';
                        printIframe.style.bottom = '0';
                        printIframe.style.width = '0';
                        printIframe.style.height = '0';
                        printIframe.style.border = '0';
                        document.body.appendChild(printIframe);
                    }
                    var pri = printIframe.contentWindow;
                    pri.document.open();
                    pri.document.write('<!DOCTYPE html><html><head><title>Business Credit Application - <?php echo htmlspecialchars($ticket['trackid']); ?></title>');
                    pri.document.write('<style>');
                    pri.document.write('@page { size: portrait; margin: 10mm; }');
                    pri.document.write('* { box-sizing: border-box; }');
                    pri.document.write('body { font-family: Arial, Helvetica, sans-serif; margin: 0; padding: 0; color: #2d3748; background: #fff; font-size: 11px; }');
                    pri.document.write('table { width: 100% !important; border-collapse: collapse; }');
                    pri.document.write('th, td { box-sizing: border-box; font-size: 11px; }');
                    pri.document.write('img { max-height: 46px; }');
                    pri.document.write('div { box-shadow: none !important; }');
                    pri.document.write('div[style*="max-width"] { max-width: 100% !important; padding: 10px !important; margin: 0 !important; }');
                    pri.document.write('</style>');
                    pri.document.write('</head><body>');
                    pri.document.write(content.innerHTML);
                    pri.document.write('</body></html>');
                    pri.document.close();
                    setTimeout(function() {
                        pri.focus();
                        pri.print();
                    }, 250);
                }
                </script>
                <style>
                @media print {
                    .header, .nav, .sidebar, .ticket__actions, .ticket__responses, .ticket__sidebar, .ticket__params, .no-print, .main__header, .categories__head, .block--notes, form, .ticket__replies, .ticket__replies_link, .ticket__replies_list, .original-message .block--head, .tooltype {
                        display: none !important;
                    }
                    .main, .main__content, .ticket, .ticket__body, .ticket__body_block, .block--description {
                        display: block !important;
                        width: 100% !important;
                        max-width: 100% !important;
                        margin: 0 !important;
                        padding: 0 !important;
                        border: none !important;
                        box-shadow: none !important;
                        float: none !important;
                    }
                    @page {
                        size: portrait;
                        margin: 10mm;
                    }
                }
                </style>
                <?php
            }

            $is_voi_ticket = (intval($ticket['category']) == 11 || (isset($hesk_settings['categories'][$ticket['category']]['name']) && (stripos($hesk_settings['categories'][$ticket['category']]['name'], 'Vehicle Order') !== false || stripos($hesk_settings['categories'][$ticket['category']]['name'], 'Order Intake') !== false)));
            if ($is_voi_ticket)
            {
                ?>
                <div class="no-print" style="margin-bottom: 15px; display: flex; justify-content: flex-end; gap: 10px;">
                    <button type="button" class="btn btn--blue-border" onclick="printVehicleOrder();" style="display: inline-flex; align-items: center; gap: 8px;">
                        <svg class="icon icon-print" style="width: 16px; height: 16px;">
                            <use xlink:href="../img/sprite.svg#icon-print"></use>
                        </svg>
                        Print Vehicle Order Intake
                    </button>
                </div>
                <script>
                function printVehicleOrder() {
                    var content = document.getElementById('vehicle-order-intake-content');
                    if (!content) {
                        window.print();
                        return;
                    }
                    var printIframe = document.getElementById('printVehicleOrderFrame');
                    if (!printIframe) {
                        printIframe = document.createElement('iframe');
                        printIframe.id = 'printVehicleOrderFrame';
                        printIframe.style.position = 'fixed';
                        printIframe.style.right = '0';
                        printIframe.style.bottom = '0';
                        printIframe.style.width = '0';
                        printIframe.style.height = '0';
                        printIframe.style.border = '0';
                        document.body.appendChild(printIframe);
                    }
                    var pri = printIframe.contentWindow;
                    pri.document.open();
                    pri.document.write('<!DOCTYPE html><html><head><title>Vehicle Order Intake - <?php echo htmlspecialchars($ticket['trackid']); ?></title>');
                    pri.document.write('<style>');
                    pri.document.write('@page { size: landscape; margin: 8mm; }');
                    pri.document.write('* { box-sizing: border-box; }');
                    pri.document.write('body { font-family: Arial, Helvetica, sans-serif; margin: 0; padding: 0; color: #1e293b; background: #fff; font-size: 10px; }');
                    pri.document.write('table { width: 100% !important; border-collapse: collapse; }');
                    pri.document.write('th, td { box-sizing: border-box; font-size: 10px; }');
                    pri.document.write('img { max-height: 40px; }');
                    pri.document.write('div { box-shadow: none !important; }');
                    pri.document.write('div[style*="max-width"] { max-width: 100% !important; padding: 5px !important; margin: 0 !important; }');
                    pri.document.write('.no-print { display: none !important; }');
                    pri.document.write('</style>');
                    pri.document.write('</head><body>');
                    pri.document.write(content.innerHTML);
                    pri.document.write('</body></html>');
                    pri.document.close();
                    setTimeout(function() {
                        pri.focus();
                        pri.print();
                    }, 250);
                }
                </script>
                <style>
                .voi-ticket-fs-bar {
                    display: flex;
                    justify-content: flex-end;
                    align-items: center;
                    margin-bottom: 10px;
                }
                .voi-ticket-fs-btn {
                    font-family: inherit;
                    font-weight: 600;
                    font-size: 0.8rem;
                    border-radius: 6px;
                    padding: 6px 12px;
                    cursor: pointer;
                    border: 1px solid #0c783c;
                    background: #ffffff;
                    color: #0c783c;
                    display: inline-flex;
                    align-items: center;
                    gap: 6px;
                    transition: all 0.15s ease;
                }
                .voi-ticket-fs-btn:hover {
                    background: #0c783c;
                    color: #ffffff;
                }
                #vehicle-order-intake-content.voi-ticket-fullscreen {
                    position: fixed !important;
                    top: 0 !important;
                    left: 0 !important;
                    right: 0 !important;
                    bottom: 0 !important;
                    width: 100vw !important;
                    height: 100vh !important;
                    max-width: 100vw !important;
                    z-index: 99999 !important;
                    margin: 0 !important;
                    border-radius: 0 !important;
                    border: none !important;
                    overflow-y: auto !important;
                    padding: 20px 24px !important;
                    box-sizing: border-box !important;
                    background: #ffffff !important;
                }
                #vehicle-order-intake-content.voi-ticket-fullscreen table[style*="min-width"] {
                    min-width: 100% !important;
                }
                </style>
                <script>
                document.addEventListener('DOMContentLoaded', function() {
                    var content = document.getElementById('vehicle-order-intake-content');
                    if (!content) return;
                    var tableWrap = null;
                    var divs = content.querySelectorAll('div');
                    for (var i = 0; i < divs.length; i++) {
                        if (divs[i].querySelector('table[style*="min-width"]') || (divs[i].style.overflowX === 'auto' && divs[i].querySelector('table'))) {
                            tableWrap = divs[i];
                            break;
                        }
                    }
                    if (!tableWrap) return;

                    var bar = document.createElement('div');
                    bar.className = 'voi-ticket-fs-bar no-print';
                    bar.innerHTML = '<button type="button" class="voi-ticket-fs-btn" id="voi_ticket_fs_btn" title="Toggle Full Screen">' +
                        '<svg id="voi_tfs_icon_expand" style="width:14px;height:14px;fill:none;stroke:currentColor;stroke-width:2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 8V4h4M20 8V4h-4M4 16v4h4M20 16v4h-4"/></svg>' +
                        '<svg id="voi_tfs_icon_collapse" style="width:14px;height:14px;fill:none;stroke:currentColor;stroke-width:2;display:none" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 4v4H4M16 4v4h4M8 20v-4H4M16 20v-4h4"/></svg>' +
                        '<span id="voi_tfs_label">Expand Full Screen</span>' +
                        '</button>';
                    tableWrap.parentNode.insertBefore(bar, tableWrap);

                    var fsBtn = document.getElementById('voi_ticket_fs_btn');
                    var fsLabel = document.getElementById('voi_tfs_label');
                    var iconExpand = document.getElementById('voi_tfs_icon_expand');
                    var iconCollapse = document.getElementById('voi_tfs_icon_collapse');

                    function setTicketFullscreen(isFs) {
                        if (isFs) {
                            content.classList.add('voi-ticket-fullscreen');
                            document.body.style.overflow = 'hidden';
                            if (fsLabel) fsLabel.textContent = 'Exit Full Screen';
                            if (iconExpand) iconExpand.style.display = 'none';
                            if (iconCollapse) iconCollapse.style.display = 'inline';
                        } else {
                            content.classList.remove('voi-ticket-fullscreen');
                            document.body.style.overflow = '';
                            if (fsLabel) fsLabel.textContent = 'Expand Full Screen';
                            if (iconExpand) iconExpand.style.display = 'inline';
                            if (iconCollapse) iconCollapse.style.display = 'none';
                        }
                    }

                    fsBtn.addEventListener('click', function() {
                        setTicketFullscreen(!content.classList.contains('voi-ticket-fullscreen'));
                    });

                    document.addEventListener('keydown', function(e) {
                        if (e.key === 'Escape' && content.classList.contains('voi-ticket-fullscreen')) {
                            setTicketFullscreen(false);
                        }
                    });
                });
                </script>
                <?php
            }

            if ($ticket['message_html'] != '')
            {
                ?>
                <div class="block--description browser-default" <?php if (in_array(intval($ticket['category']), array(9, 10))) echo 'id="credit-app-content"'; elseif ($is_voi_ticket) echo 'id="vehicle-order-intake-wrapper"'; ?>>
                    <p><?php echo $ticket['message_html']; ?></p>
                    <p></p>
                </div>               
                <?php
            }
         
?>

<?php
if ($ticket['category'] == 4): ?>
<div style="margin: 15px 0 20px 0; background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 6px; padding: 12px 18px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
    <div>
        <h4 style="margin: 0; color: #166534; font-size: 15px; font-weight: 600;">
            <i class="fa fa-id-card-o" style="margin-right: 6px;"></i> Business Card Requests
        </h4>
        <small style="color: #4b5563;">Click any "📋 Copy" to copy individual fields, or use the spreadsheet buttons to copy data directly for your tracking spreadsheet.</small>
    </div>
    <div>
        <button type="button" class="btn btn-success btn-sm" onclick="copyAllCardsSpreadsheetRows()" style="font-weight: 600; font-size: 12px; padding: 6px 14px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">
            📋 Copy All Cards for Spreadsheet
        </button>
    </div>
</div>
<?php endif; ?>

<?php
$index = 1;
                $ticket_items = hesk_dbQuery("SELECT * FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."tickets_items` WHERE `ticket_id`='".hesk_dbEscape($_GET['track'])."' ");
                while ($titem=hesk_dbFetchAssoc($ticket_items))
                {
					if($ticket['category'] ==2){
                ?>
					<?php if($ticket['items_options'] == 1){ ?>
					<div class="panel panel-default">
					  <div class="panel-heading">Computer Item <?php echo $index; ?> </div>
					  <div class="panel-body">
						   <div class="col-sm-3 nopadding">
					  <div class="form-group">
						<select class="form-control" name="computer_type" id="computer_type">
						<option value="">Computer Type</option>    
						<option value="Laptop" <?php if($titem['computer_type'] == "Laptop"){ echo "selected"; } ?> >Laptop</option>
							<option value="Desktop" <?php if($titem['computer_type'] == "Desktop"){ echo "selected"; } ?>>Desktop</option>
							<option value="Workstation" <?php if($titem['computer_type'] == "Workstation"){ echo "selected"; } ?>>Workstation</option>
						</select>
					  </div>
					</div>

					<div class="col-sm-3 nopadding">
					  <div class="form-group">
						<select class="form-control" name="computer_operating_system[]" id="computer_operating_system">
						<option value="">Operating System</option>    
						<option value="Windows" <?php if($titem['computer_operating_system'] == "Windows"){ echo "selected"; } ?>>Windows</option>
							<option value="Linux" <?php if($titem['computer_operating_system'] == "Linux"){ echo "selected"; } ?>>Linux</option>
							<option value="Mac" <?php if($titem['computer_operating_system'] == "Mac"){ echo "selected"; } ?>>Mac</option>
						</select>
					  </div>
					</div>

					<div class="col-sm-3 nopadding">
					  <div class="form-group">
						<input type="text" class="form-control" id="computer_processor" name="computer_processor[]" value="<?php echo $titem['computer_processor']; ?>" placeholder="Processor Type" disabled="disabled">
						 
					  </div>
					</div>

					<div class="col-sm-3 nopadding">
					  <div class="form-group">
						<input type="text" class="form-control" id="computer_ram" name="computer_ram[]" value="<?php echo $titem['computer_ram']; ?>" placeholder="RAM" disabled="disabled">
					  </div>
					</div>

					<div class="col-sm-3 nopadding">
					  <div class="form-group">
						<input type="text" class="form-control" id="computer_storage" name="computer_storage[]" value="<?php echo $titem['computer_storage']; ?>" placeholder="Storage Capacity" disabled="disabled">
					  </div>
					</div>

					<div class="col-sm-3 nopadding">
					  <div class="form-group">
						<input type="text" class="form-control" id="computer_graphics" name="computer_graphics[]" value="<?php echo $titem['computer_graphics']; ?>" placeholder="Graphics" disabled="disabled">
					  </div>
					</div>

					<div class="col-sm-3 nopadding">
					  <div class="form-group">
						<input type="text" class="form-control" id="computer_screen" name="computer_screen[]" value="<?php echo $titem['computer_screen']; ?>" placeholder="Screen Size" disabled="disabled">
					  </div>
					</div>

					<div class="col-sm-3 nopadding">
					  <div class="form-group">Keyboard: <br>
						<?php echo $titem['computer_keyboard']; ?> 
					  </div>
					</div>

					<div class="col-sm-3 nopadding">
					  <div class="form-group">Mouse: <br>
						<?php echo $titem['computer_mouse']; ?> 
					  </div>
					</div>

					<div class="col-sm-3 nopadding">
					  <div class="form-group">Monitor: <br>
						<?php echo $titem['computer_monitor']; ?> 
					  </div>
					</div>

					<div class="col-sm-3 nopadding">
					  <div class="form-group">
						<input type="text" class="form-control" id="computer_budget" name="computer_budget[]"  value="<?php echo $titem['computer_budget']; ?>" placeholder="Budget" disabled="disabled">
					  </div>
					</div>

					<div class="col-sm-3 nopadding">
					  <div class="form-group">
						<div class="input-group">
						 
							
						<textarea cols="5" rows="3" style="width: 163px; height: 107px;" class="form-control" id="computer_comments" name="computer_comments[]" value="<?php echo $titem['computer_comments']; ?>" placeholder="Comments"  disabled="disabled"> <?php echo $titem['computer_comments']; ?> </textarea>
							<!--<input type="text" class="form-control" id="computer_comments" name="computer_comments[]" value="<?php echo $titem['computer_comments']; ?>" placeholder="Comments"  disabled="disabled">-->
						  <div class="input-group-btn">
							
						  </div>
						</div>
					  </div>
					</div>
						  
					<?php if ($ticket['category'] == 2 && hesk_checkPermission('can_add_vendor',0)): ?>
					<div class="col-sm-3 nopadding">
					<div class="form-group"><br>

					<a href="#sidepopup" class="form-control" onclick="set_vals('<?php echo $ticket['trackid']; ?>','<?php echo $titem['id']; ?>','')">Add Vendor</a>
					  </div>
					</div>
					<?php else: ?>
						  <div class="col-sm-3 nopadding">
					<div class="form-group"><br>
					&nbsp;
					  </div>
					</div>
					 <?php
					endif;
					?>	
						  
					<div class="clear"></div>

					  </div>
					  
					</div>
					<?php } ?>
					<?php if($ticket['items_options'] == 2){  ?>
					<div class="panel panel-default" id="item-option-2" >
					  <div class="panel-heading">Toner Item <?php echo $index; ?></div>
					  <div class="panel-body">
						   <div class="col-sm-3 nopadding">
					  <div class="form-group">
						<input type="text" class="form-control" id="printer_make" name="printer_make[]" value="<?php echo $titem['printer_make']; ?>" placeholder="Make" disabled="disabled">
					  </div>
					</div>

					<div class="col-sm-3 nopadding">
					  <div class="form-group">
						<input type="text" class="form-control" id="printer_model" name="printer_model[]" value="<?php echo $titem['printer_model']; ?>" placeholder="Model" disabled="disabled">
					  </div>
					</div>

					<div class="col-sm-3 nopadding">
					  <div class="form-group">
						<input type="text" class="form-control" id="printer_used_by" name="printer_used_by[]" value="<?php echo $titem['printer_used_by']; ?>" placeholder="Used BY"  disabled="disabled">
					  </div>
					</div>

					<div class="col-sm-3 nopadding">
					  <div class="form-group">
						<input type="text" class="form-control" id="printer_catridge_make" name="printer_catridge_make[]" value="<?php echo $titem['printer_catridge_make']; ?>" placeholder="Toner Catridge Make" disabled="disabled">
					  </div>
					</div>

					<div class="col-sm-3 nopadding">
					  <div class="form-group">
						<input type="text" class="form-control" id="printer_catridge_model" name="printer_catridge_model[]" value="<?php echo $titem['printer_catridge_model']; ?>" placeholder="Toner Catridge Model" disabled="disabled">
					  </div>
					</div>

					<div class="col-sm-3 nopadding">
					  <div class="form-group">
						<input type="text" class="form-control" id="printer_quantity" name="printer_quantity[]" value="<?php echo $titem['printer_quantity']; ?>" placeholder="Quantity" disabled="disabled">
					  </div>
					</div>

					<div class="col-sm-3 nopadding">
					  <div class="form-group">
						<input type="text" class="form-control" id="printer_budget" name="printer_budget[]" value="<?php echo $titem['printer_budget']; ?>" placeholder="Budget" disabled="disabled">
					  </div>
					</div>

					<div class="col-sm-3 nopadding">
					  <div class="form-group">
						<div class="input-group">
						<!--<input type="text" class="form-control" id="printer_comments" name="printer_comments[]" value="<?php //echo $titem['printer_comments']; ?>" placeholder="Comments" disabled="disabled">-->
							
						<textarea class="form-control" cols="5" rows="3" id="printer_comments" name="printer_comments[]"  placeholder="Comments" disabled><?php echo $titem['printer_comments']; ?></textarea>
							
						  <div class="input-group-btn">
						  </div>
						</div>
					  </div>
					</div>

			<?php if ($ticket['category'] == 2 && hesk_checkPermission('can_add_vendor',0)): ?>
					<div class="col-sm-3 nopadding">
					<div class="form-group"><br>
					<a href="#sidepopup" class="form-control" onclick="set_vals('<?php echo $ticket['trackid']; ?>','<?php echo $titem['id']; ?>','')">Add Vendor</a>
					  </div>
					</div>
					<?php else: ?>
						  <div class="col-sm-3 nopadding">
					<div class="form-group"><br>
					&nbsp;
					  </div>
					</div>
					 <?php
					endif;
					?>
					
			
					<div class="clear"></div>

					  </div>

	</div>
					<?php } ?>
					<?php if($ticket['items_options'] == 3){ ?>
					<div class="panel panel-default">
					  <div class="panel-heading">Stationary Item <?php echo $index; ?></div>
					  <div class="panel-body">

					  <div id="education_fields">

							</div>
						   <div class="col-sm-3 nopadding">
					  <div class="form-group">Item<br>
						  
						    <textarea style="width: 163px; height: 107px;" class="form-control" id="stationary_item" name="stationary_item[]" value="<?php echo $titem['stationary_item']; ?>" placeholder="Description" disabled><?php echo $titem['stationary_item']; ?></textarea>
						  
						<!-- <input type="text" class="form-control" id="stationary_item" name="stationary_item[]" value="<?php //echo $titem['stationary_item']; ?>" placeholder="Description" disabled> -->
					  </div>
					</div>

					<div class="col-sm-3 nopadding">
					  <div class="form-group">Quantity<br>
						<input type="text" class="form-control" id="stationary_quantity" name="stationary_quantity[]" value="<?php echo $titem['stationary_quantity']; ?>" placeholder="Quantity" disabled>
					  </div>
					</div>

					<div class="col-sm-3 nopadding">
					  <div class="form-group">Budget<br>
						<input type="text" class="form-control" id="stationary_budget" name="stationary_budget[]" value="<?php echo $titem['stationary_budget']; ?>" placeholder="Budget" disabled>
					  </div>
					</div>

					<div class="col-sm-3 nopadding">
					  <div class="form-group">Remarks<br>
						<!--<input type="text" class="form-control" id="stationary_remarks" name="stationary_remarks[]" value="<?php echo $titem['stationary_remarks']; ?>" placeholder="Remarks" disabled> -->
						  
						   <textarea style="width: 163px; height: 107px;" class="form-control" cols="5" rows="3" id="stationary_remarks" name="stationary_remarks[]" value="<?php echo $titem['stationary_remarks']; ?>" placeholder="Remarks" disabled><?php echo $titem['stationary_remarks']; ?></textarea>
						  
						  
						  
					  </div>
					</div>

					<?php if ($ticket['category'] == 2 && hesk_checkPermission('can_add_vendor',0)): ?>
					<div class="col-sm-3 nopadding">
					<div class="form-group"><br>
						<?php $checkVendorApproved = hesk_checkVendorApproved($ticket['trackid'],$titem['id']);
						if($checkVendorApproved == 0)
						{
						?>
					<a href="#sidepopup" class="form-control" onclick="set_vals('<?php echo $ticket['trackid']; ?>','<?php echo $titem['id']; ?>','')">Add Vendor</a>
						<?php
						}else{
							echo "Approved";
						}	
						?>
					  </div>
					</div>
					<?php else: ?>
						  <div class="col-sm-3 nopadding">
					<div class="form-group"><br>
					&nbsp;
					  </div>
					</div>
					 <?php
									endif;
									?>	  

					<div class="clear"></div>

					  </div>

					</div>
					<?php } ?>
					<?php if($ticket['items_options'] == 4){ ?>
					<div class="panel panel-default">
					  <div class="panel-heading">Others Item <?php echo $index; ?></div>
					  <div class="panel-body">

					 
						   <div class="col-sm-3 nopadding">
					  <div class="form-group">Description<br>
						<!--<input type="text" class="form-control" id="description" name="description[]" value="<?php echo $titem['description']; ?>" placeholder="Description" disabled>-->
						  
						  <textarea style="width: 163px; height: 107px;" class="form-control" id="description" name="description[]" value="<?php echo $titem['description']; ?>" placeholder="Description" disabled><?php echo $titem['description']; ?></textarea>
					  </div>
					</div>

					<div class="col-sm-3 nopadding">
					  <div class="form-group">Quantity<br>
						<input type="text" class="form-control" id="quantity" name="quantity[]" value="<?php echo $titem['quantity']; ?>" placeholder="Quantity" disabled>
					  </div>
					</div>

					<div class="col-sm-3 nopadding">
					  <div class="form-group">Budget<br>
						<input type="text" class="form-control" id="budget" name="budget[]" value="<?php echo $titem['budget']; ?>" placeholder="Budget" disabled>
					  </div>
					</div>

					<div class="col-sm-3 nopadding">
					  <div class="form-group">Remarks<br>
						<!--<input type="text" class="form-control" id="remarks" name="remarks[]" value="<?php echo $titem['remarks']; ?>" placeholder="Remarks" disabled>-->
						   <textarea style="width: 163px; height: 107px;" class="form-control" cols="5" rows="3" id="remarks" name="remarks[]" value="<?php echo $titem['remarks']; ?>" placeholder="Remarks" disabled><?php echo $titem['remarks']; ?></textarea>

						  
					  </div>
					</div>
						  
					<div class="col-sm-3 nopadding">
					  <div class="form-group">Unit<br>
						<input type="text" class="form-control" id="unit" name="unit[]" value="<?php echo $titem['unit']; ?>" disabled>
					  </div>
					</div>	  

					<?php if ($ticket['category'] == 2 && hesk_checkPermission('can_add_vendor',0)): ?>
					<div class="col-sm-3 nopadding">
					<div class="form-group"><br>
					<a href="#sidepopup" class="form-control" onclick="set_vals('<?php echo $ticket['trackid']; ?>','<?php echo $titem['id']; ?>','')">Add Vendor</a>
					  </div>
					</div>
					<?php else: ?>
						  <div class="col-sm-3 nopadding">
					<div class="form-group"><br>
					&nbsp;
					  </div>
					</div>
					 <?php
									endif;
									?>	  

					<div class="clear"></div>

					  </div>

					</div>
					<?php } ?>

			
                <?php
					}
					
					if($ticket['category'] == 4){
						$business_phone = $titem['business_phone'];
						$formatted_phone = preg_replace('/(\d{3})(\d{3})(\d{4})/', '$1-$2-$3', $business_phone);
						$cell = $titem['cell'];
						$formatted_cell = preg_replace('/(\d{3})(\d{3})(\d{4})/', '$1-$2-$3', $cell);
					 ?>
			<div class="panel panel-default business-card-item" id="bc-card-<?php echo $index; ?>" style="border: 1px solid #dcdfe6; border-radius: 6px; box-shadow: 0 2px 6px rgba(0,0,0,0.04); margin-bottom: 20px;">
  <div class="panel-heading" style="background: #f8fafc; border-bottom: 1px solid #e2e8f0; padding: 12px 16px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
    <strong style="font-size: 14px; color: #1e293b;">
        Business Card #<?php echo $index; ?>: <?php echo htmlspecialchars($titem['card_name'] . ' ' . $titem['lastname']); ?>
    </strong>
    <div>
        <button type="button" class="btn btn--blue-border btn--small" onclick="copyCardSpreadsheetRow(<?php echo $index; ?>)" title="Copy this card as a spreadsheet row (tab-separated) for Excel / Google Sheets" style="padding: 4px 10px; font-size: 12px; font-weight: 600;">
            📋 Copy Row for Spreadsheet
        </button>
    </div>
  </div>
  <div class="panel-body" style="padding: 16px;">
       <div class="col-sm-3 nopadding" style="padding: 0 8px 10px 0;">
          <div class="form-group" style="font-size:12px; margin-bottom: 0;">
            <label style="font-weight: 600; color: #475569; display: flex; justify-content: space-between;">First Name <span class="copy-field-btn" onclick="copyFieldValue('bc_fn_<?php echo $index; ?>')" style="cursor: pointer; color: #0c783c; font-size: 11px;">📋 Copy</span></label>
            <input type="text" class="form-control" id="bc_fn_<?php echo $index; ?>" value="<?php echo htmlspecialchars($titem['card_name']); ?>" readonly style="background: #fff; cursor: text; user-select: text !important;">
          </div>
       </div>
	  
       <div class="col-sm-3 nopadding" style="padding: 0 8px 10px 0;">
          <div class="form-group" style="font-size:12px; margin-bottom: 0;">
            <label style="font-weight: 600; color: #475569; display: flex; justify-content: space-between;">Last Name <span class="copy-field-btn" onclick="copyFieldValue('bc_ln_<?php echo $index; ?>')" style="cursor: pointer; color: #0c783c; font-size: 11px;">📋 Copy</span></label>
            <input type="text" class="form-control" id="bc_ln_<?php echo $index; ?>" value="<?php echo htmlspecialchars($titem['lastname']); ?>" readonly style="background: #fff; cursor: text; user-select: text !important;">
          </div>
       </div>	  

       <div class="col-sm-3 nopadding" style="padding: 0 8px 10px 0;">
          <div class="form-group" style="font-size:12px; margin-bottom: 0;">
            <label style="font-weight: 600; color: #475569; display: flex; justify-content: space-between;">Title <span class="copy-field-btn" onclick="copyFieldValue('bc_title_<?php echo $index; ?>')" style="cursor: pointer; color: #0c783c; font-size: 11px;">📋 Copy</span></label>
            <input type="text" class="form-control" id="bc_title_<?php echo $index; ?>" value="<?php echo htmlspecialchars($titem['title']); ?>" readonly style="background: #fff; cursor: text; user-select: text !important;">
          </div>
       </div>

       <div class="col-sm-3 nopadding" style="padding: 0 0 10px 0;">
          <div class="form-group" style="font-size:12px; margin-bottom: 0;">
            <label style="font-weight: 600; color: #475569; display: flex; justify-content: space-between;">Business Phone <span class="copy-field-btn" onclick="copyFieldValue('bc_bphone_<?php echo $index; ?>')" style="cursor: pointer; color: #0c783c; font-size: 11px;">📋 Copy</span></label>
            <input type="text" class="form-control" id="bc_bphone_<?php echo $index; ?>" value="<?php echo htmlspecialchars($formatted_phone); ?>" readonly style="background: #fff; cursor: text; user-select: text !important;">
          </div>
       </div>

       <div class="col-sm-2 nopadding" style="padding: 0 8px 10px 0;">
          <div class="form-group" style="font-size:12px; margin-bottom: 0;">
            <label style="font-weight: 600; color: #475569; display: flex; justify-content: space-between;">Extension <span class="copy-field-btn" onclick="copyFieldValue('bc_ext_<?php echo $index; ?>')" style="cursor: pointer; color: #0c783c; font-size: 11px;">📋 Copy</span></label>
            <input type="text" class="form-control" id="bc_ext_<?php echo $index; ?>" value="<?php echo htmlspecialchars($titem['extension']); ?>" readonly style="background: #fff; cursor: text; user-select: text !important;">
          </div>
       </div>

       <div class="col-sm-5 nopadding" style="padding: 0 8px 10px 0;">
          <div class="form-group" style="font-size:12px; margin-bottom: 0;">
            <label style="font-weight: 600; color: #475569; display: flex; justify-content: space-between;">Email ID <span class="copy-field-btn" onclick="copyFieldValue('bc_email_<?php echo $index; ?>')" style="cursor: pointer; color: #0c783c; font-size: 11px;">📋 Copy</span></label>
            <input type="text" class="form-control" id="bc_email_<?php echo $index; ?>" value="<?php echo htmlspecialchars($titem['card_email']); ?>" readonly style="background: #fff; cursor: text; user-select: text !important;">
          </div>
       </div>

       <div class="col-sm-5 nopadding" style="padding: 0 0 10px 0;">
          <div class="form-group" style="font-size:12px; margin-bottom: 0;">
            <label style="font-weight: 600; color: #475569; display: flex; justify-content: space-between;">Cell Phone <span class="copy-field-btn" onclick="copyFieldValue('bc_cell_<?php echo $index; ?>')" style="cursor: pointer; color: #0c783c; font-size: 11px;">📋 Copy</span></label>
            <input type="text" class="form-control" id="bc_cell_<?php echo $index; ?>" value="<?php echo htmlspecialchars($formatted_cell); ?>" readonly style="background: #fff; cursor: text; user-select: text !important;">
          </div>
       </div>

<?php 
if ($ticket['category'] == 4 && hesk_checkPermission('can_add_vendor',0)): ?>
<div class="col-sm-12 nopadding" style="margin-top: 10px; border-top: 1px dashed #e2e8f0; padding-top: 10px;">
<a href="#sidepopup" class="btn btn--blue-border btn--small" onclick="set_vals('<?php echo $ticket['trackid']; ?>','<?php echo $titem['id']; ?>','<?php echo htmlspecialchars(addslashes($titem['card_name'] . ' ' . $titem['lastname'])); ?>')">Add Vendor to Item #<?php echo $index; ?></a>
</div>
<?php endif; ?>	  

<div class="clear"></div>
  
  </div>
  
</div>

			<?php
					}
                $index++;
                }
                ?> 

<?php if ($ticket['category'] == 4): ?>
<script>
function showCopyToast(msg) {
    var toast = document.getElementById('hesk-copy-toast');
    if (!toast) {
        toast = document.createElement('div');
        toast.id = 'hesk-copy-toast';
        toast.style.cssText = 'position: fixed; bottom: 24px; right: 24px; z-index: 99999; background: #1e293b; color: #fff; padding: 10px 18px; border-radius: 6px; box-shadow: 0 4px 12px rgba(0,0,0,0.15); font-size: 13px; font-weight: 500; display: flex; align-items: center; gap: 8px; transition: opacity 0.2s ease, transform 0.2s ease; opacity: 0; transform: translateY(10px); pointer-events: none;';
        document.body.appendChild(toast);
    }
    toast.innerHTML = '<span style="color:#22c55e;font-size:16px;">✓</span> ' + msg;
    toast.style.opacity = '1';
    toast.style.transform = 'translateY(0)';
    if (window._copyToastTimeout) clearTimeout(window._copyToastTimeout);
    window._copyToastTimeout = setTimeout(function() {
        toast.style.opacity = '0';
        toast.style.transform = 'translateY(10px)';
    }, 2800);
}

function copyTextToClipboard(text, successMsg) {
    if (!text && text !== '') return;
    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(text).then(function() {
            showCopyToast(successMsg || 'Copied to clipboard');
        }).catch(function() {
            fallbackCopyText(text, successMsg);
        });
    } else {
        fallbackCopyText(text, successMsg);
    }
}

function fallbackCopyText(text, successMsg) {
    var textArea = document.createElement('textarea');
    textArea.value = text;
    textArea.style.position = 'fixed';
    textArea.style.top = '-9999px';
    textArea.style.left = '-9999px';
    document.body.appendChild(textArea);
    textArea.focus();
    textArea.select();
    try {
        var successful = document.execCommand('copy');
        if (successful) {
            showCopyToast(successMsg || 'Copied to clipboard');
        } else {
            prompt('Copy manually (Ctrl+C / Cmd+C):', text);
        }
    } catch (err) {
        prompt('Copy manually (Ctrl+C / Cmd+C):', text);
    }
    document.body.removeChild(textArea);
}

function copyFieldValue(elementId) {
    var el = document.getElementById(elementId);
    if (!el) return;
    var val = el.value || el.innerText || '';
    copyTextToClipboard(val, 'Copied "' + (val.length > 25 ? val.substring(0, 22) + '...' : val) + '"');
}

function copyCardSpreadsheetRow(cardIndex) {
    var fn = (document.getElementById('bc_fn_' + cardIndex) || {}).value || '';
    var ln = (document.getElementById('bc_ln_' + cardIndex) || {}).value || '';
    var title = (document.getElementById('bc_title_' + cardIndex) || {}).value || '';
    var phone = (document.getElementById('bc_bphone_' + cardIndex) || {}).value || '';
    var ext = (document.getElementById('bc_ext_' + cardIndex) || {}).value || '';
    var email = (document.getElementById('bc_email_' + cardIndex) || {}).value || '';
    var cell = (document.getElementById('bc_cell_' + cardIndex) || {}).value || '';
    
    var rowText = [fn, ln, title, phone, ext, email, cell].join('\t');
    copyTextToClipboard(rowText, 'Card #' + cardIndex + ' copied for spreadsheet!');
}

function copyAllCardsSpreadsheetRows() {
    var items = document.querySelectorAll('.business-card-item');
    if (!items.length) {
        showCopyToast('No business cards found');
        return;
    }
    var rows = [];
    items.forEach(function(cardEl) {
        var idAttr = cardEl.id || '';
        var match = idAttr.match(/bc-card-(\d+)/);
        if (match) {
            var idx = match[1];
            var fn = (document.getElementById('bc_fn_' + idx) || {}).value || '';
            var ln = (document.getElementById('bc_ln_' + idx) || {}).value || '';
            var title = (document.getElementById('bc_title_' + idx) || {}).value || '';
            var phone = (document.getElementById('bc_bphone_' + idx) || {}).value || '';
            var ext = (document.getElementById('bc_ext_' + idx) || {}).value || '';
            var email = (document.getElementById('bc_email_' + idx) || {}).value || '';
            var cell = (document.getElementById('bc_cell_' + idx) || {}).value || '';
            rows.push([fn, ln, title, phone, ext, email, cell].join('\t'));
        }
    });
    if (rows.length) {
        copyTextToClipboard(rows.join('\n'), 'All ' + rows.length + ' cards copied for spreadsheet!');
    }
}
</script>
<?php endif; ?>
<?php //if ($ticket['category'] == 3 && hesk_checkPermission('can_add_vendor',0)){ ?>
		<!--<a href="#sidepopup" class="form-control" onclick="set_vals('<?php //echo $ticket['trackid']; ?>','1','')">Add Vendor</a>-->	
			<?php //}?>
<!--<a href="#sidepopup" class="btn btn-full">Open Pop up Modal</a>-->

<div id="sidepopup" class="modalDialog">
	
    <div>	<a href="#close" title="Close" class="close">X</a>

<div class="modelpaddy">
	<h2>Add Vendor to <div id="item_desc"></div></h2>
     
    <form action="add_vendor.php" method="post">
		<input type="hidden" name="ticket_trackid" id="ticket_trackid" value="">
	<input type="hidden" name="item_id" id="item_id" value="">
    <div class="form-group">
    <lable>Name</lable>   	
    <input type="text" class="form-control" id="vendor_name" name="vendor_name" maxlength="50" required="">
    </div>
    
    <div class="form-group">
    <lable>Message</lable>  
	<input type="text" class="form-control" id="vendor_message" name="vendor_message" maxlength="50">
    </div>

	<div class="form-group">
    <lable>Quantity</lable>  
	<input type="number" class="form-control" id="vendor_quantity" name="vendor_quantity" maxlength="50" required="">
    </div>
		
	<div class="form-group">
    <lable>Unit</lable>  
	<input type="text" class="form-control" id="vendor_unit" name="vendor_unit" maxlength="50" required="">
    </div>	
	
	<div class="form-group">
    <lable>Unit Rate</lable>  
	<input type="number" class="form-control" id="vendor_rate" name="vendor_rate" maxlength="50" required="" max="1000" step="0.01">
    </div>	
	
	<div class="form-group">
    <lable>Total Amount</lable>  
	<input type="number" class="form-control" id="vendor_amount" name="vendor_amount" maxlength="50" required="" max="100000" step="0.01">
    </div>	

 <div class="form-group">
        <button class="btn btn-full" type="submit" value="Submit" ripple="ripple">SUBMIT<div class="ripple--container"></div></button>
        <a class="btn btn-full" href="#close" ripple="ripple">CLOSE<div class="ripple--container"></div></a>
    </div>
        
   </form> 
   
  </div>      
    </div>
</div>
			
<?php 
            /* custom fields after message */
            foreach ($hesk_settings['custom_fields'] as $k=>$v)
            {   if( $v['name'] == "Predictive index completed"){   continue;  }
                if ($v['use'] && $v['place'] && hesk_is_custom_field_in_category($k, $ticket['category']) )
                {
                    switch ($v['type'])
                    {
                        case 'email':
                            $ticket[$k] = '<a href="mailto:'.$ticket[$k].'">'.$ticket[$k].'</a>';
                            break;
                    }

                    echo '
					<div>
                        <span class="custom-field-title">'.$v['name:'].'</span>
                        <span>'.$ticket[$k].'</span>
					</div>';
                }
            }

            /* Print attachments */
            hesk_listAttachments($ticket['attachments'], 0 , $i);

            // Show suggested KB articles
            if ($hesk_settings['kb_enable'] && $hesk_settings['kb_recommendanswers'] && ! empty($ticket['articles']) )
            {
                $suggested = array();
                $suggested_list = '';

                // Get article info from the database
                $articles = hesk_dbQuery("SELECT `id`,`subject` FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."kb_articles` WHERE `id` IN (".preg_replace('/[^0-9\,]/', '', $ticket['articles']).")");
                while ($article=hesk_dbFetchAssoc($articles))
                {
                    $suggested[$article['id']] = '<a href="../knowledgebase.php?article='.$article['id'].'">'.$article['subject'].'</a>';
                }

                // Loop through the IDs to preserve the order they were suggested in
                $articles = explode(',', $ticket['articles']);
                foreach ($articles as $article)
                {
                    if ( isset($suggested[$article]) )
                    {
                        $suggested_list .= $suggested[$article];
                    }
                }

                // Finally print suggested articles
                if ( strlen($suggested_list) )
                {
                    ?>
                    <div class="block--suggested">
                        <b><?php echo $hesklang['taws']; ?></b>
                        <?php
                        if ($_SESSION['show_suggested']){
                            echo $suggested_list;
                        } else {
                            echo '<a href="Javascript:void(0)" onclick="hesk_toggleLayerDisplay(\'suggested_articles\')">'.$hesklang['sska'].'</a>
                                        <span id="suggested_articles" style="display:none">'.$suggested_list.'</span>';
                        }
                        ?>
                    </div>
                    <?php
                }
            }
            ?>

            <div class="block--notes">
                <?php
                $res = hesk_dbQuery("SELECT t1.*, t2.`name` FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."notes` AS t1 LEFT JOIN `".hesk_dbEscape($hesk_settings['db_pfix'])."users` AS t2 ON t1.`who` = t2.`id` WHERE `ticket`='".intval($ticket['id'])."' ORDER BY t1.`id` " . ($hesk_settings['new_top'] ? 'DESC' : 'ASC') );
                while ($note = hesk_dbFetchAssoc($res)) {
                    ?>
                    <div class="note">
                        <div class="note__head">
                            <div class="name">
                                <?php echo $hesklang['noteby']; ?>
                                <b><?php echo ($note['name'] ? $note['name'] : $hesklang['e_udel']); ?></b>
                                &raquo;
                                <time class="timeago tooltip" datetime="<?php echo date("c", strtotime($note['dt'])) ; ?>" title="<?php echo hesk_date($note['dt'], true); ?>"><?php echo hesk_date($note['dt'], true); ?></time>
                            </div>
                            <?php
                            if ($can_del_notes || $note['who'] == $_SESSION['id'])
                            {
                            ?>
                            <div class="actions">
                                <a class="tooltip" href="edit_note.php?track=<?php echo $trackingID; ?>&amp;Refresh=<?php echo mt_rand(10000,99999); ?>&amp;note=<?php echo $note['id']; ?>&amp;token=<?php hesk_token_echo(); ?>" title="<?php echo $hesklang['ednote']; ?>">
                                    <svg class="icon icon-edit-ticket">
                                        <use xlink:href="<?php echo HESK_PATH; ?>img/sprite.svg#icon-edit-ticket"></use>
                                    </svg>
                                </a>
                                <a class="tooltip" href="admin_ticket.php?track=<?php echo $trackingID; ?>&amp;Refresh=<?php echo mt_rand(10000,99999); ?>&amp;delnote=<?php echo $note['id']; ?>&amp;token=<?php hesk_token_echo(); ?>" onclick="return hesk_confirmExecute('<?php echo hesk_makeJsString($hesklang['delnote']).'?'; ?>');" title="<?php echo $hesklang['delnote']; ?>">
                                    <svg class="icon icon-delete">
                                        <use xlink:href="<?php echo HESK_PATH; ?>img/sprite.svg#icon-delete"></use>
                                    </svg>
                                </a>
                            </div>
                            <?php } ?>
                        </div>
                        <div class="note__description">
                            <p><?php echo $note['message']; ?></p>
                        </div>
                        <div class="note__attachments">
                            <?php
                            // Attachments
                            if ( $hesk_settings['attachments']['use'] && strlen($note['attachments']) )
                            {
                                echo strlen($note['message']) ? '<br>' : '';

                                $att = explode(',', substr($note['attachments'], 0, -1) );
                                $num = count($att);
                                foreach ($att as $myatt)
                                {
                                    list($att_id, $att_name) = explode('#', $myatt);

                                    // Can edit and delete note (attachments)?
                                    if ($can_del_notes || $note['who'] == $_SESSION['id'])
                                    {
                                        // If this is the last attachment and no message, show "delete ticket" link
                                        if ($num == 1 && strlen($note['message']) == 0)
                                        {
                                            echo '<a class="tooltip" data-ztt_vertical_offset="0" style="margin-right: 8px;" href="admin_ticket.php?delnote='.$note['id'].'&amp;track='.$trackingID.'&amp;Refresh='.mt_rand(10000,99999).'&amp;token='.hesk_token_echo(0).'" onclick="return hesk_confirmExecute(\''.hesk_makeJsString($hesklang['pda']).'\');" title="'.$hesklang['dela'].'">
                                                    <svg class="icon icon-delete" style="text-decoration: none; vertical-align: text-bottom;">
                                                        <use xlink:href="'. HESK_PATH .'img/sprite.svg#icon-delete"></use>
                                                    </svg>                                            
                                                </a> &raquo;';
                                        }
                                        // Show "delete attachment" link
                                        else
                                        {
                                            echo '<a class="tooltip" data-ztt_vertical_offset="0" style="margin-right: 8px;" href="admin_ticket.php?delatt='.$att_id.'&amp;note='.$note['id'].'&amp;track='.$trackingID.'&amp;Refresh='.mt_rand(10000,99999).'&amp;token='.hesk_token_echo(0).'" onclick="return hesk_confirmExecute(\''.hesk_makeJsString($hesklang['pda']).'\');" title="'.$hesklang['dela'].'">
                                                    <svg class="icon icon-delete" style="vertical-align: text-bottom;">
                                                        <use xlink:href="'. HESK_PATH .'img/sprite.svg#icon-delete"></use>
                                                    </svg>
                                                </a> &raquo;';
                                        }
                                    }

                                    echo '
				<a href="../download_attachment.php?att_id='.$att_id.'&amp;track='.$trackingID.'" title="'.$hesklang['dnl'].' '.$att_name.'">
				    <svg class="icon icon-attach" style="vertical-align: text-bottom;">
                        <use xlink:href="'. HESK_PATH .'img/sprite.svg#icon-attach"></use>
                    </svg>
                </a>
				<a class="underline" href="../download_attachment.php?att_id='.$att_id.'&amp;track='.$trackingID.'" title="'.$hesklang['dnl'].' '.$att_name.'">'.$att_name.'</a><br>
				';
                                }
                            }
                            ?>
                        </div>
                    </div>
                    <?php
                }
                ?>
                <button class="btn btn--blue-border" type="button" onclick="hesk_toggleLayerDisplay('notesDiv')">
                    <svg class="icon icon-note">
                        <use xlink:href="<?php echo HESK_PATH; ?>img/sprite.svg#icon-note"></use>
                    </svg>&nbsp;&nbsp;
                    <?php echo $hesklang['addnote']; ?>
                </button>
                <div id="notesDiv" style="display:<?php echo isset($_SESSION['note_message']) ? 'block' : 'none'; ?>; margin-top: 20px">
                    <form id="notesform" method="post" action="admin_ticket.php" class="form" enctype="multipart/form-data">
                        <i><?php echo $hesklang['nhid']; ?></i><br>
                        <textarea class="form-control" name="notemsg" rows="6" cols="60" style="height: auto; resize: vertical; transition: none;"><?php echo isset($_SESSION['note_message']) ? stripslashes(hesk_input($_SESSION['note_message'])) : ''; ?></textarea>
                        <?php
                        // attachments
                        if ($hesk_settings['attachments']['use'])
                        {
                        ?>
                            <div class="attachments">
                                <div class="block--attach">
                                    <svg class="icon icon-attach">
                                        <use xlink:href="<?php echo HESK_PATH; ?>img/sprite.svg#icon-attach"></use>
                                    </svg>
                                    <div>
                                        <?php echo $hesklang['attachments'] . ':<br>'; ?>
                                    </div>
                                </div>
                                <?php
                                require_once(HESK_PATH . 'inc/attachments.inc.php');
                                build_dropzone_markup(true, 'notesFiledrop');
                                display_dropzone_field(HESK_PATH . 'upload_attachment.php', true, 'notesFiledrop');
                                dropzone_display_existing_files(hesk_SESSION_array('note_attachments'), 'notesFiledrop');
                                ?>
                            </div>
                        <?php
                        }
                        ?>
                        <button type="submit" class="btn btn-full">
                            <?php echo $hesklang['sub_note']; ?>
                        </button>
                        <input type="hidden" name="track" value="<?php echo $trackingID; ?>">
                        <input type="hidden" id="time_worked_notes" name="time_worked_notes" value="">
                        &nbsp;
                        <input type="hidden" name="token" value="<?php hesk_token_echo(); ?>">
                    </form>
                </div>
            </div>
        </article>
        <?php

        if ( ! $hesk_settings['new_top'])
        {
            hesk_printTicketReplies();
        }

        /* Reply form on bottom? */
        if ($can_reply && ! $hesk_settings['reply_top'])
        {
            hesk_printReplyForm();
        }

        $random=rand(10000,99999);

        // Prepare one-click action to open/resolve a ticket
        $status_action = '';
        if ($ticket['status'] == 3)
        {
            if ($can_reply)
            {
                $status_action = '[<a href="change_status.php?track='.$trackingID.'&amp;s=1&amp;Refresh='.$random.'&amp;token='.hesk_token_echo(0).'">'.$hesklang['open_action'].'</a>]';
            }
        }
        elseif ($can_resolve)
        {
            $status_action = '[<a href="change_status.php?track='.$trackingID.'&amp;s=3&amp;Refresh='.$random.'&amp;token='.hesk_token_echo(0).'">'.$hesklang['close_action'].'</a>]';
        }
        ?>
    </div>
    <div class="ticket__params">
        <section class="params--bar" style="padding-left: 0">
            <?php echo hesk_getAdminButtons(); ?>
        </section>
        <section class="params--block params">
            <!-- Ticket status -->
			<?php //echo "<pre>"; print_r($_SESSION); ?>
			<?php if (hesk_checkPermission('can_assign_others',0)): ?>
            <div class="row ts" id="ticket-status-div" <?php echo strlen($status_action) ? 'style="margin-bottom: 10px;"' : ''; ?>>
                <div class="title"><label for="select_s"><?php echo $hesklang['ticket_status']; ?>:</label></div>
                <?php if ($can_reply): ?>
                <div class="value dropdown-select center out-close">
                    <form action="change_status.php" method="post">
                        <select id="select_s" name="s" onchange="this.form.submit()">
                            <?php echo hesk_get_status_select('', $can_resolve, $ticket['status']); ?>
                        </select>
                        <input type="hidden" name="track" value="<?php echo $trackingID; ?>">
                        <input type="hidden" name="token" value="<?php hesk_token_echo(); ?>">
                    </form>
                </div>
                <?php else: ?>
                <div class="value center">
                    <?php echo hesk_get_admin_ticket_status($ticket['status']); ?>
                </div>
                <?php
                endif;
                ?>
            </div>
			<?php endif ?>
            <!-- Ticket one click open/resolve -->
            <?php if (strlen($status_action)): ?>
            <div class="row">
                <div class="title">&nbsp;</div>
                <div class="value center out-close">
                    <?php echo $status_action; ?>
                </div>
            </div>
            <?php
            endif;
            ?>

            <!-- Ticket category -->
            <div class="row">
                <div class="title">
                    <label for="select_category">
                        <?php echo $hesklang['category']; ?>:
                    </label>
                </div>
                <?php if (strlen($categories_options) && ($can_change_cat || $can_change_own_cat)): ?>
                <form action="move_category.php" method="post">
                    <div class="value dropdown-select center out-close">
                        <select id="select_category" name="category" onchange="this.form.submit()">
                            <?php echo $categories_options; ?>
                        </select>
                    </div>
                    <input type="hidden" name="track" value="<?php echo $trackingID; ?>">
                    <input type="hidden" name="token" value="<?php hesk_token_echo(); ?>">
                </form>
                <?php else: ?>
                <div class="value center out-close">
                    <?php echo $category['name']; ?>
                </div>
                <?php
                endif;
                ?>
            </div>

            <!-- Ticket priority -->
            <div class="row">
                <div class="title">
                    <label for="select_priority">
                        <?php echo $hesklang['priority']; ?>:
                    </label>
                </div>
                <?php if ($can_reply): ?>
                <form action="priority.php" method="post">
                    <div class="dropdown-select center out-close priority">
                        <select id="select_priority" name="priority" onchange="this.form.submit()">
                            <?php echo implode('', $options); ?>
                        </select>
                    </div>
                    <input type="hidden" name="track" value="<?php echo $trackingID; ?>">
                    <input type="hidden" name="token" value="<?php hesk_token_echo(); ?>">
                </form>
                <?php else: ?>
                <div class="value center out-close">
                    <?php if ($ticket['priority'] == 0): ?>
                    <span class="priority0"><?php echo $hesklang['critical']; ?></span>
                    <?php elseif ($ticket['priority'] == 1): ?>
                    <span class="priority1"><?php echo $hesklang['high']; ?></span>
                    <?php elseif ($ticket['priority'] == 2): ?>
                    <span class="priority2"><?php echo $hesklang['medium']; ?></span>
                    <?php else: ?>
                    <span class="priority3"><?php echo $hesklang['low']; ?></span>
                    <?php endif; ?>
                </div>
                <?php
                endif;
                ?>
            </div>

            <!-- Ticket assigned to -->
            <div class="row">
                <div class="title">
                    <label for="select_owner">
                        <?php echo $hesklang['assigned_to']; ?>:
                    </label>
                </div> 
                <?php if (hesk_checkPermission('can_assign_others',0)): ?>
				<?php
				//print_r($admins);
				?>
                <form action="assign_owner.php" method="post">
                    <div class="value dropdown-select center out-close searchable">
                        <select id="select_owner" name="owner" onchange="this.form.submit()">
                            <option value="-1"> &gt; <?php echo $hesklang['unas']; ?> &lt; </option>
                            <?php
                            foreach ($admins as $k=>$v)
                            {
								//if($_SESSION['user'] == 'emp' || strpos($_SESSION['user'], 'emp')) {
								echo '<option value="'.$k.'" '.($k == $ticket['owner'] ? 'selected' : '').'>'.$v.'</option>';
								//}	
                            }
                            ?>
                        </select>
                        <input type="hidden" name="track" value="<?php echo $trackingID; ?>">
                        <input type="hidden" name="token" value="<?php hesk_token_echo(); ?>">
                        <?php
                        if (!$ticket['owner'])
                        {
                            echo '<input type="hidden" name="unassigned" value="1">';
                        }
                        ?>
                    </div>
                </form>
                <style>
                .dropdown-select .dropdown-list {
                    max-height: 280px !important;
                    overflow-y: auto !important;
                    overflow-x: hidden !important;
                    min-width: 240px !important;
                }
                .dropdown-select .dropdown-list > li {
                    background-color: #ffffff !important;
                    color: #0c783c !important;
                    cursor: pointer !important;
                }
                .dropdown-select .dropdown-list > li:hover,
                .dropdown-select .dropdown-list > li[data-option]:hover,
                .dropdown-select .dropdown-list > li a:hover,
                .dropdown-select .dropdown-list > li[data-option].selected:hover {
                    background-color: #0c783c !important;
                    color: #ffffff !important;
                }
                .dropdown-select .dropdown-list > li.selected,
                .dropdown-select .dropdown-list > li[data-option].selected {
                    background-color: #e6f4ea !important;
                    color: #0c783c !important;
                    font-weight: 600 !important;
                }
                .dropdown-select .dropdown-list > li.dropdown-search-item,
                .dropdown-select .dropdown-list > li.dropdown-search-item:hover {
                    position: -webkit-sticky !important;
                    position: sticky !important;
                    top: 0 !important;
                    z-index: 10 !important;
                    background-color: #ffffff !important;
                    color: #333333 !important;
                    padding: 8px 10px !important;
                    height: auto !important;
                    border-bottom: 1px solid #e2e8f0 !important;
                    cursor: default !important;
                    display: block !important;
                }
                .dropdown-select .dropdown-search-wrap {
                    position: relative !important;
                    width: 100% !important;
                }
                .dropdown-select .dropdown-search-wrap .icon-search {
                    width: 14px !important;
                    height: 14px !important;
                    position: absolute !important;
                    left: 9px !important;
                    top: 50% !important;
                    transform: translateY(-50%) !important;
                    fill: #0c783c !important;
                    pointer-events: none !important;
                }
                .dropdown-select .dropdown-search-input {
                    width: 100% !important;
                    height: 32px !important;
                    padding: 5px 8px 5px 28px !important;
                    font-size: 13px !important;
                    border: 1px solid #0c783c !important;
                    border-radius: 4px !important;
                    outline: none !important;
                    box-sizing: border-box !important;
                    color: #26282a !important;
                    background: #fbfbfb !important;
                }
                .dropdown-select .dropdown-search-input:focus {
                    border-color: #0c783c !important;
                    background: #ffffff !important;
                    box-shadow: 0 0 0 2px rgba(12, 120, 60, 0.15) !important;
                }
                </style>
                <script>
                $(document).ready(function() {
                    var $ownerSelect = $('#select_owner');
                    var $dropdown = $ownerSelect.closest('.dropdown-select');

                    function ensureOwnerSearch() {
                        var $list = $dropdown.find('.dropdown-list');
                        if ($list.length && !$list.find('.dropdown-search-item').length) {
                            var heskPath = $('input[type="hidden"][name="HESK_PATH"]').val() || '../';
                            var searchHtml = '<li class="dropdown-search-item noclose">' +
                                '<div class="dropdown-search-wrap">' +
                                '<svg class="icon icon-search" style="width:14px;height:14px;position:absolute;left:9px;top:50%;transform:translateY(-50%);fill:#0c783c;pointer-events:none;"><use xlink:href="' + heskPath + 'img/sprite.svg#icon-search"></use></svg>' +
                                '<input type="text" class="dropdown-search-input" placeholder="Search staff..." autocomplete="off">' +
                                '</div></li>';
                            $list.prepend(searchHtml);
                        }
                    }

                    ensureOwnerSearch();
                    setTimeout(ensureOwnerSearch, 100);
                    setTimeout(ensureOwnerSearch, 300);
                    setTimeout(ensureOwnerSearch, 800);

                    $('body').on('click', '.dropdown-search-item, .dropdown-search-input', function(e) {
                        e.stopPropagation();
                    });

                    $dropdown.on('click', '.label', function() {
                        setTimeout(function() {
                            if ($dropdown.hasClass('active')) {
                                var $input = $dropdown.find('.dropdown-search-input');
                                $input.val('').focus();
                                $dropdown.find('.dropdown-list li[data-option]').show();
                                $dropdown.find('.no-search-results').remove();
                            }
                        }, 160);
                    });

                    $dropdown.on('input keyup', '.dropdown-search-input', function(e) {
                        if (e.which === 13 || e.which === 27) return;
                        var q = $(this).val().toLowerCase().trim();
                        var $list = $(this).closest('.dropdown-list');
                        var count = 0;
                        $list.find('li[data-option]').each(function() {
                            var text = $(this).text().toLowerCase();
                            if (!q || text.indexOf(q) !== -1) {
                                $(this).show();
                                count++;
                            } else {
                                $(this).hide();
                            }
                        });
                        $list.find('.no-search-results').remove();
                        if (count === 0) {
                            $list.append('<li class="no-search-results noclose" style="padding:10px 16px;color:#888;font-size:13px;font-style:italic;cursor:default;display:block;">No matches found</li>');
                        }
                    });

                    $dropdown.on('keydown', '.dropdown-search-input', function(e) {
                        var $list = $(this).closest('.dropdown-list');
                        if (e.which === 13) {
                            e.preventDefault();
                            var $visible = $list.find('li[data-option]:visible');
                            if ($visible.length) {
                                $visible.first().trigger('click');
                            }
                        } else if (e.which === 27) {
                            $dropdown.removeClass('active');
                            $list.slideUp(150);
                        }
                    });
                });
                </script>
                <style>
                .voi-ticket-fs-bar {
                    display: flex;
                    justify-content: flex-end;
                    align-items: center;
                    margin-bottom: 10px;
                }
                .voi-ticket-fs-btn {
                    font-family: inherit;
                    font-weight: 600;
                    font-size: 0.8rem;
                    border-radius: 6px;
                    padding: 6px 12px;
                    cursor: pointer;
                    border: 1px solid #0c783c;
                    background: #ffffff;
                    color: #0c783c;
                    display: inline-flex;
                    align-items: center;
                    gap: 6px;
                    transition: all 0.15s ease;
                }
                .voi-ticket-fs-btn:hover {
                    background: #0c783c;
                    color: #ffffff;
                }
                #vehicle-order-intake-content.voi-ticket-fullscreen {
                    position: fixed !important;
                    top: 0 !important;
                    left: 0 !important;
                    right: 0 !important;
                    bottom: 0 !important;
                    width: 100vw !important;
                    height: 100vh !important;
                    max-width: 100vw !important;
                    z-index: 99999 !important;
                    margin: 0 !important;
                    border-radius: 0 !important;
                    border: none !important;
                    overflow-y: auto !important;
                    padding: 20px 24px !important;
                    box-sizing: border-box !important;
                    background: #ffffff !important;
                }
                #vehicle-order-intake-content.voi-ticket-fullscreen table[style*="min-width"] {
                    min-width: 100% !important;
                }
                </style>
                <script>
                document.addEventListener('DOMContentLoaded', function() {
                    var content = document.getElementById('vehicle-order-intake-content');
                    if (!content) return;
                    var tableWrap = null;
                    var divs = content.querySelectorAll('div');
                    for (var i = 0; i < divs.length; i++) {
                        if (divs[i].querySelector('table[style*="min-width"]') || (divs[i].style.overflowX === 'auto' && divs[i].querySelector('table'))) {
                            tableWrap = divs[i];
                            break;
                        }
                    }
                    if (!tableWrap) return;

                    var bar = document.createElement('div');
                    bar.className = 'voi-ticket-fs-bar no-print';
                    bar.innerHTML = '<button type="button" class="voi-ticket-fs-btn" id="voi_ticket_fs_btn" title="Toggle Full Screen">' +
                        '<svg id="voi_tfs_icon_expand" style="width:14px;height:14px;fill:none;stroke:currentColor;stroke-width:2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 8V4h4M20 8V4h-4M4 16v4h4M20 16v4h-4"/></svg>' +
                        '<svg id="voi_tfs_icon_collapse" style="width:14px;height:14px;fill:none;stroke:currentColor;stroke-width:2;display:none" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 4v4H4M16 4v4h4M8 20v-4H4M16 20v-4h4"/></svg>' +
                        '<span id="voi_tfs_label">Expand Full Screen</span>' +
                        '</button>';
                    tableWrap.parentNode.insertBefore(bar, tableWrap);

                    var fsBtn = document.getElementById('voi_ticket_fs_btn');
                    var fsLabel = document.getElementById('voi_tfs_label');
                    var iconExpand = document.getElementById('voi_tfs_icon_expand');
                    var iconCollapse = document.getElementById('voi_tfs_icon_collapse');

                    function setTicketFullscreen(isFs) {
                        if (isFs) {
                            content.classList.add('voi-ticket-fullscreen');
                            document.body.style.overflow = 'hidden';
                            if (fsLabel) fsLabel.textContent = 'Exit Full Screen';
                            if (iconExpand) iconExpand.style.display = 'none';
                            if (iconCollapse) iconCollapse.style.display = 'inline';
                        } else {
                            content.classList.remove('voi-ticket-fullscreen');
                            document.body.style.overflow = '';
                            if (fsLabel) fsLabel.textContent = 'Expand Full Screen';
                            if (iconExpand) iconExpand.style.display = 'inline';
                            if (iconCollapse) iconCollapse.style.display = 'none';
                        }
                    }

                    fsBtn.addEventListener('click', function() {
                        setTicketFullscreen(!content.classList.contains('voi-ticket-fullscreen'));
                    });

                    document.addEventListener('keydown', function(e) {
                        if (e.key === 'Escape' && content.classList.contains('voi-ticket-fullscreen')) {
                            setTicketFullscreen(false);
                        }
                    });
                });
                </script>
                <?php else: ?>
                <div class="value center out-close">
                    <?php //echo print_r($admins);//$ticket['owner'].'kkk';
                    echo isset($admins[$ticket['owner']]) ? '<b>'.$admins[$ticket['owner']].'</b>' : '<b>'.$hesklang['unas'].'</b>';
                    ?>
                </div>
                <?php
                endif;
                ?>
            </div>

            <!-- Ticket one click assign to self -->
            <?php if (!$ticket['owner'] && $can_assign_self): ?>
            <div class="row">
                <div class="title">&nbsp;</div>
                <div class="value center out-close">
                    <?php echo '[<a class="link" href="assign_owner.php?track='.$trackingID.'&amp;owner='.$_SESSION['id'].'&amp;token='.hesk_token_echo(0).'&amp;unassigned=1">'.$hesklang['asss'].'</a>]'; ?>
                </div>
            </div>
            <?php
            endif;
            ?>
        </section>
        <section class="params--block details accordion visible">
            <h4 class="accordion-title">
                <span><?php echo $hesklang['ticket_details']; ?></span>
                <svg class="icon icon-chevron-down">
                    <use xlink:href="<?php echo HESK_PATH; ?>img/sprite.svg#icon-chevron-down"></use>
                </svg>
            </h4>
            <div class="accordion-body" style="display:block">
                <div class="row">
                    <div class="title"><?php echo $hesklang['trackID']; ?>:</div>
                    <div class="value"><?php echo $trackingID; ?></div>
                </div>
                <?php
                if ($hesk_settings['sequential'])
                {
                    ?>
                    <div class="row">
                        <div class="title"><?php echo $hesklang['seqid']; ?>:</div>
                        <div class="value"><?php echo $ticket['id']; ?></div>
                    </div>
                    <?php
                }
                ?>
                <div class="row">
                    <div class="title"><?php echo $hesklang['created_on']; ?>:</div>
                    <div class="value"><?php echo hesk_date($ticket['dt'], true); ?></div>
                </div>
                <div class="row">
                    <div class="title"><?php echo $hesklang['last_update']; ?>:</div>
                    <div class="value"><?php echo hesk_date($ticket['lastchange'], true); ?></div>
                </div>
                <div class="row">
                    <div class="title"><?php echo $hesklang['replies']; ?>:</div>
                    <div class="value"><?php echo $ticket['replies']; ?></div>
                </div>
                <div class="row">
                    <div class="title"><?php echo $hesklang['last_replier']; ?>:</div>
                    <div class="value"><?php echo $ticket['repliername']; ?></div>
                </div>
                <?php
                if ($hesk_settings['time_worked'])
                {
                ?>
                <div class="row">
                    <div class="title"><?php echo $hesklang['ts']; ?>:</div>
                    <?php
                    if ($can_reply || $can_edit)
                    {
                        ?>
                    <div class="value">
                        <a href="javascript:" onclick="hesk_toggleLayerDisplay('modifytime')">
                            <?php echo $ticket['time_worked']; ?>
                        </a>

                        <?php $t = hesk_getHHMMSS($ticket['time_worked']); ?>

                        <div id="modifytime" style="display:none">
                            <form class="form" method="post" action="admin_ticket.php">
                                <div class="form-group">
                                    <label for="hours"><?php echo $hesklang['hh']; ?></label>
                                    <input class="form-control" type="text" id="hours" name="h" value="<?php echo $t[0]; ?>" autocomplete="off">
                                </div>
                                <div class="form-group">
                                    <label for="minutes"><?php echo $hesklang['mm']; ?></label>
                                    <input class="form-control" type="text" id="minutes" name="m" value="<?php echo $t[1]; ?>" autocomplete="off">
                                </div>
                                <div class="form-group">
                                    <label for="seconds"><?php echo $hesklang['ss']; ?></label>
                                    <input class="form-control" type="text" id="seconds" name="s" value="<?php echo $t[2]; ?>" autocomplete="off">
                                </div>

                                <button style="display: inline-flex; width: auto; height: 48px; padding: 0 16px" class="btn btn-full" type="submit"><?php echo $hesklang['save']; ?></button>
                                <a class="btn btn--blue-border" href="Javascript:void(0)" onclick="Javascript:hesk_toggleLayerDisplay('modifytime')"><?php echo $hesklang['cancel']; ?></a>
                                <input type="hidden" name="track" value="<?php echo $trackingID; ?>" />
                                <input type="hidden" name="token" value="<?php hesk_token_echo(); ?>" />
                            </form>
                        </div>
                    </div>
                        <?php
                    }
                    else
                    {
                        echo '<div class="value">' . $ticket['time_worked'] . '</div>';
                    }
                    ?>
                </div>
                <?php
                }
                ?>
                <div class="row">
                    <div class="title"><?php echo $hesklang['due_date']; ?></div>
                    <?php
                    $hesk_settings['datepicker'] = array();
                    $due_date = $hesklang['none'];
                    $datepicker_due_date = '';
                    if ($ticket['due_date'] != null) {
                        $datepicker_due_date = hesk_date($ticket['due_date'], true, true, false);
                        $hesk_settings['datepicker']['#new-due-date']['timestamp'] = $datepicker_due_date;
                        $due_date = hesk_format_due_date($datepicker_due_date, false);
                        $datepicker_due_date = hesk_datepicker_format_date($datepicker_due_date);
                    }

                    if ($can_due_date)
                    {
                        $hesk_settings['datepicker']['#new-due-date']['position'] = 'left bottom';
                        ?>
                        <div class="value">
                            <a href="javascript:" onclick="hesk_toggleLayerDisplay('modifyduedate')" class="showme" id="toggleDP">
                                <?php echo $due_date; ?>
                            </a>
                            <div id="modifyduedate" style="display:none">
                                <form class="form" method="post" action="admin_ticket.php">
                                    <section class="param calendar">
                                        <div class="calendar--button" id="due-date-button">
                                            <!--
                                            <button type="button">
                                                <svg class="icon icon-calendar">
                                                    <use xlink:href="<?php echo HESK_PATH; ?>img/sprite.svg#icon-calendar"></use>
                                                </svg>
                                            </button>
                                            -->
                                            <input name="new-due-date" id="new-due-date"
                                                   data-datepicker-position="left top"
                                                   value="<?php echo $datepicker_due_date; ?>"
                                                   type="text" class="datepicker">
                                        </div>
                                        <div class="calendar--value pt10 pb10" style="<?php echo $datepicker_due_date == '' ? '' : 'display: block'; ?>;">
                                            <span><?php echo $datepicker_due_date; ?></span>
                                            <i class="close">
                                                <svg class="icon icon-close">
                                                    <use xlink:href="<?php echo HESK_PATH; ?>img/sprite.svg#icon-close"></use>
                                                </svg>
                                            </i>
                                        </div>
                                    </section>
                                    <button style="display: inline-flex; width: auto; height: 48px; padding: 0 16px" class="btn btn-full" type="submit"><?php echo $hesklang['save']; ?></button>
                                    <a class="btn btn--blue-border" href="Javascript:void(0)" onclick="Javascript:hesk_toggleLayerDisplay('modifyduedate')"><?php echo $hesklang['cancel']; ?></a>
                                    <input type="hidden" name="track" value="<?php echo $trackingID; ?>" />
                                    <input type="hidden" name="token" value="<?php hesk_token_echo(); ?>" />
                                    <input type="hidden" name="action" value="due_date">
                                </form>
                            </div>
                        </div>
                        <?php
                    } else {
                        ?>
                        <div class="value">
                            <?php echo $due_date; ?>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </div>
        </section>
        <?php
        // Display previous tickets
        if ( ! empty($ticket['email']))
        {
            // How many previous tickets should we show?
            $show_previous_tickets = 5;

            // If the ticket has multiple emails, search for the first one only
            $first_email = strpos($ticket['email'], ',') ? strtok($ticket['email'], ',') : $ticket['email'];

            // Get recent tickets, ordered by last change
            $res = hesk_dbQuery("SELECT `trackid`, `status`, `subject` FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."tickets` WHERE ".hesk_myCategories()." AND ".hesk_myOwnership()." AND `id` <> ".$ticket['id']." AND `email` <> '' AND ".hesk_dbFormatEmail($first_email)." ORDER BY `lastchange` DESC LIMIT " . ($show_previous_tickets+1));
            $past_num = hesk_dbNumRows($res);
            ?>
            <section class="params--block details accordion <?php if ($past_num > 0) echo 'visible'; ?>">
                <h4 class="accordion-title">
                    <span><?php echo $hesklang['previous_tickets']; ?></span>
                    <svg class="icon icon-chevron-down">
                        <use xlink:href="<?php echo HESK_PATH; ?>img/sprite.svg#icon-chevron-down"></use>
                    </svg>
                </h4>
                <div class="accordion-body" <?php if ($past_num > 0) echo 'style="display:block"'; ?>>
                    <?php
                    $i = 0;
                    while ($past_ticket = hesk_dbFetchAssoc($res)) {
                        $i++;
                        if ($i > $show_previous_tickets) {
                            hesk_dbFreeResult($res);
                            break;
                        }
                        ?>
                        <div>
                            <?php if (isset($hesk_settings['statuses'][$past_ticket['status']]['class'])): ?>
                                <span class="dot bg-<?php echo $hesk_settings['statuses'][$past_ticket['status']]['class']; ?>" title="<?php echo $hesk_settings['statuses'][$past_ticket['status']]['name']; ?>"></span>
                            <?php else: ?>
                                <span class="dot" style="background-color:<?php echo $hesk_settings['statuses'][$past_ticket['status']]['color']; ?>" title="<?php echo $hesk_settings['statuses'][$past_ticket['status']]['name']; ?>"></span>
                            <?php endif; ?>
                            <a href="admin_ticket.php?track=<?php echo $past_ticket['trackid']; ?>&amp;Refresh=<?php echo rand(10000,99999); ?>"><?php echo $past_ticket['subject']; ?></a>
                        </div>
                        <?php
                    }

                    if ($past_num > 0 && $i > $show_previous_tickets) {
                        echo '<br><a href="find_tickets.php?q='.urlencode($first_email).'&amp;what=email&amp;s_my=1&amp;s_ot=1&amp;s_un=1">'.$hesklang['all_previous'].'<a>';
                    } elseif ($past_num == 0) {
                        echo sprintf($hesklang['no_previous'], hesk_htmlspecialchars($first_email));
                    }
                    ?>
                </div>
            </section>
            <?php
        }

        /* Display ticket history */
        if (strlen($ticket['history']))
        {
            $history_pieces = explode('</li>', $ticket['history'], -1);

            ?>
            <section class="params--block history accordion">
                <h4 class="accordion-title">
                    <span><?php echo $hesklang['thist']; ?></span>
                    <svg class="icon icon-chevron-down">
                        <use xlink:href="<?php echo HESK_PATH; ?>img/sprite.svg#icon-chevron-down"></use>
                    </svg>
                </h4>
                <div class="accordion-body">
                    <?php
                    foreach ($history_pieces as $history_piece) {
                        $history_piece = str_replace('<li class="smaller">', '', $history_piece);
                        $date_and_contents = explode(' | ', $history_piece);
                        if ( ! isset($date_and_contents[1])) {
                            $date_and_contents[1] = $date_and_contents[0];
                            $date_and_contents[0] = '';
                        }
                    ?>
                    <div class="row">
                        <div class="title"><?php echo $date_and_contents[0]; ?></div>
                        <div class="value"><?php echo $date_and_contents[1]; ?></div>
                    </div>
                    <?php } ?>
                </div>
            </section>
            <?php
        }
        ?>
    </div>
</div>

<a href="#" class="back-to-top"><?php echo $hesklang['btt']; ?></a>

<?php
/* Clear unneeded session variables */
hesk_cleanSessionVars('ticket_message');
hesk_cleanSessionVars('time_worked');
hesk_cleanSessionVars('note_message');
hesk_cleanSessionVars('ar_attachments');
hesk_cleanSessionVars('note_attachments');

$hesk_settings['print_status_select_box_jquery'] = true;

require_once(HESK_PATH . 'inc/footer.inc.php');


/*** START FUNCTIONS ***/


function hesk_listAttachments($attachments='', $reply=0, $white=1)
{
	global $hesk_settings, $hesklang, $trackingID, $can_edit, $can_delete;

	/* Attachments disabled or not available */
	if ( ! $hesk_settings['attachments']['use'] || ! strlen($attachments) )
    {
    	return false;
    }

	/* List attachments */
	$att=explode(',',substr($attachments, 0, -1));
    echo '<div class="block--uploads" style="display: block;">';
	foreach ($att as $myatt)
	{
		list($att_id, $att_name) = explode('#', $myatt);

        /* Can edit and delete tickets? */
        if ($can_edit && $can_delete)
        {
        	echo '<a class="tooltip" data-ztt_vertical_offset="0" style="margin-right: 8px;" title="'.$hesklang['dela'].'" href="admin_ticket.php?delatt='.$att_id.'&amp;reply='.$reply.'&amp;track='.$trackingID.'&amp;Refresh='.mt_rand(10000,99999).'&amp;token='.hesk_token_echo(0).'" onclick="return hesk_confirmExecute(\''.hesk_makeJsString($hesklang['pda']).'\');">
        	    <svg class="icon icon-delete" style="width: 16px; height: 16px; vertical-align: text-bottom;">
                    <use xlink:href="'. HESK_PATH .'img/sprite.svg#icon-delete"></use>
                </svg>
            </a> &raquo;';
        }

		echo '
		<a title="'.$hesklang['dnl'].' '.$att_name.'" href="../download_attachment.php?att_id='.$att_id.'&amp;track='.$trackingID.'">
            <svg class="icon icon-attach" style="width: 16px; height: 16px; margin-right: 0px; vertical-align: text-bottom;">
                <use xlink:href="'. HESK_PATH .'img/sprite.svg#icon-attach"></use>
            </svg>
        </a>
		<a class="underline" title="'.$hesklang['dnl'].' '.$att_name.'" href="../download_attachment.php?att_id='.$att_id.'&amp;track='.$trackingID.'">'.$att_name.'</a><br />
        ';
	}
    echo '</div>';

    return true;
} // End hesk_listAttachments()


function hesk_getAdminButtons($isReply=0,$white=1)
{
	global $hesk_settings, $hesklang, $ticket, $reply, $trackingID, $can_edit, $can_archive, $can_delete, $can_resolve, $can_privacy, $can_export;

	$buttons = array();

    // Edit
    if ($can_edit)
    {
        $tmp = $isReply ? '&amp;reply='.$reply['id'] : '';
        if ($isReply) {
            $buttons['more']['edit'] = '
        <a id="editreply'.$reply['id'].'" href="edit_post.php?track='.$trackingID.$tmp.'" title="'.$hesklang['btn_edit'].'" style="margin-right: 15px">
            <svg class="icon icon-edit-ticket">
                <use xlink:href="'. HESK_PATH . 'img/sprite.svg#icon-edit-ticket"></use>
            </svg>
            '.$hesklang['btn_edit'].'
        </a>';
        } else {
            $buttons[] = '
        <a id="editticket" href="edit_post.php?track='.$trackingID.$tmp.'" title="'.$hesklang['btn_edit'].'">
            <svg class="icon icon-edit-ticket">
                <use xlink:href="'. HESK_PATH . 'img/sprite.svg#icon-edit-ticket"></use>
            </svg>
            '.$hesklang['btn_edit'].'
        </a>';
        }

    }


    if (!$isReply) {
        // Print ticket button
        $buttons[] = '
        <a href="../print.php?track='.$trackingID.'" title="'.$hesklang['btn_print'].'" target="_blank">
            <svg class="icon icon-print">
                <use xlink:href="' . HESK_PATH .'img/sprite.svg#icon-print"></use>
            </svg>
            '.$hesklang['btn_print'].'
        </a>';
    }


    // Lock ticket button
	if (!$isReply && $can_resolve) {
		if ($ticket['locked']) {
			$des = $hesklang['tul'] . ' - ' . $hesklang['isloc'];
            $buttons['more'][] = '
            <a id="unlock" href="lock.php?track='.$trackingID.'&amp;locked=0&amp;Refresh='.mt_rand(10000,99999).'&amp;token='.hesk_token_echo(0).'" title="'.$des.'">
                <svg class="icon icon-lock">
                    <use xlink:href="' . HESK_PATH . 'img/sprite.svg#icon-lock"></use>
                </svg> 
                '.$hesklang['btn_unlock'].'
            </a>';
		} else {
			$des = $hesklang['tlo'] . ' - ' . $hesklang['isloc'];
            $buttons['more'][] = '
            <a id="lock" href="lock.php?track='.$trackingID.'&amp;locked=1&amp;Refresh='.mt_rand(10000,99999).'&amp;token='.hesk_token_echo(0).'" title="'.$des.'">
                <svg class="icon icon-lock">
                    <use xlink:href="' . HESK_PATH . 'img/sprite.svg#icon-lock"></use>
                </svg>  
                '.$hesklang['btn_lock'].'
            </a>';
		}
	}

	// Tag ticket button
	if (!$isReply && $can_archive) {
		if ($ticket['archive']) {
        	$buttons['more'][] = '
        	<a id="untag" href="archive.php?track='.$trackingID.'&amp;archived=0&amp;Refresh='.mt_rand(10000,99999).'&amp;token='.hesk_token_echo(0).'" title="'.$hesklang['remove_archive'].'">
        	    <svg class="icon icon-tag">
                    <use xlink:href="'. HESK_PATH .'img/sprite.svg#icon-tag"></use>
                </svg> 
                '.$hesklang['btn_untag'].'
            </a>';
		} else {
        	$buttons['more'][] = '
        	<a id="tag" href="archive.php?track='.$trackingID.'&amp;archived=1&amp;Refresh='.mt_rand(10000,99999).'&amp;token='.hesk_token_echo(0).'" title="'.$hesklang['add_archive'].'">
        	    <svg class="icon icon-tag">
                    <use xlink:href="'. HESK_PATH .'img/sprite.svg#icon-tag"></use>
                </svg> 
                '.$hesklang['btn_tag'].'
            </a>';
		}
	}

	// Resend email notification button
    if (!$ticket['anonymized']) {
        $buttons['more'][] = '
        <a id="resendemail" href="resend_notification.php?track='.$trackingID.'&amp;reply='.($isReply && isset($reply['id']) ? intval($reply['id']) : 0).'&amp;Refresh='.mt_rand(10000,99999).'&amp;token='.hesk_token_echo(0).'" title="'.$hesklang['btn_resend'].'">
            <svg class="icon icon-mail-small">
                <use xlink:href="'. HESK_PATH .'img/sprite.svg#icon-mail-small"></use>
            </svg>
            '.$hesklang['btn_resend'].'
        </a>';
    }

	// Import to knowledgebase button
    if (!$isReply && $hesk_settings['kb_enable'] && hesk_checkPermission('can_man_kb',0) && !$ticket['anonymized'])
	{
		$buttons['more'][] = '
		<a id="addtoknow" href="manage_knowledgebase.php?a=import_article&amp;track='.$trackingID.'" title="'.$hesklang['import_kb'].'">
		    <svg class="icon icon-knowledge">
                <use xlink:href="'. HESK_PATH .'img/sprite.svg#icon-knowledge"></use>
            </svg>
		    '.$hesklang['btn_import_kb'].'
        </a>';
	}

    // Export ticket
    if (!$isReply && $can_export && !$ticket['anonymized'])
    {
        $buttons['more'][] = '
        <a id="exportticket" href="export_ticket.php?track='.$trackingID.'&amp;Refresh='.mt_rand(10000,99999).'&amp;token='.hesk_token_echo(0).'" title="'.$hesklang['btn_export'].'">
            <svg class="icon icon-export">
                <use xlink:href="'. HESK_PATH .'img/sprite.svg#icon-export"></use>
            </svg> 
            '.$hesklang['btn_export'].'
        </a>';
    }

    // Anonymize ticket
    if (!$isReply && $can_privacy)
    {
        $modal_id = hesk_generate_delete_modal($hesklang['confirm_anony'], $hesklang['privacy_anon_info'], 'anonymize_ticket.php?track='.$trackingID.'&amp;Refresh='.mt_rand(10000,99999).'&amp;token='.hesk_token_echo(0), $hesklang['confirm']);
		$buttons['more'][] = '
		<a id="anonymizeticket" href="javascript:" title="'.$hesklang['confirm_anony'].'" data-modal="[data-modal-id=\''.$modal_id.'\']">
		    <svg class="icon icon-anonymize">
                <use xlink:href="'. HESK_PATH .'img/sprite.svg#icon-anonymize"></use>
            </svg>
             '.$hesklang['btn_anony'].'
        </a>';
    }

	// Delete ticket or reply
	if ($can_delete)
	{
		if ($isReply)
		{
			$url = 'admin_ticket.php';
			$tmp = 'delete_post='.$reply['id'];
			$txt = $hesklang['btn_delr'];
            $modal_text = $hesklang['confirm_delete_reply'];
		}
		else
		{
			$url = 'delete_tickets.php';
			$tmp = 'delete_ticket=1';
			$txt = $hesklang['btn_delt'];
            $modal_text = $hesklang['confirm_delete_ticket'];
		}
        $modal_id = hesk_generate_delete_modal($hesklang['confirm_deletion'], $modal_text, $url.'?track='.$trackingID.'&amp;'.$tmp.'&amp;Refresh='.mt_rand(10000,99999).'&amp;token='.hesk_token_echo(0));
		$buttons['more'][] = '
		<a id="deleteticket" href="javascript:" title="'.$txt.'" data-modal="[data-modal-id=\''.$modal_id.'\']">
		    <svg class="icon icon-delete">
                <use xlink:href="'. HESK_PATH .'img/sprite.svg#icon-delete"></use>
            </svg>
		    '.$txt.'
        </a>';
	}

    // Format and return the HTML for buttons
    $button_code = '';

    foreach ($buttons as $button) {
        if (is_array($button)) {
            $more_class = $isReply ? 'more ' : '';
            $label = '
            <label>
                <span>
                    <svg class="icon icon-chevron-down">
                        <use xlink:href="' . HESK_PATH . 'img/sprite.svg#icon-chevron-down"></use>
                    </svg>
                </span>
            </label>
            ';

            if ($isReply) {
                $label = '
                <label>
                    <span>' . $hesklang['btn_more'] . '</span>
                    <svg class="icon icon-chevron-down">
                        <use xlink:href="'.HESK_PATH.'img/sprite.svg#icon-chevron-down"></use>
                    </svg>
                </label>';
            }

            $button_code .= '<div class="'.$more_class.'dropdown right out-close">';
            if (isset($button['edit']))
            {
                $button_code .= $button['edit'];
                unset($button['edit']);
            }

            $button_code .= $label.'<ul class="dropdown-list">';

            foreach ($button as $sub_button) {
                $button_code .= '<li>'.$sub_button.'</li>';
            }

            $button_code .= '</ul></div>';
        } else {
            $button_code .= $button;
        }
    }

    $button_code .= '';

    return $button_code;

} // END hesk_getAdminButtons()


function print_form()
{
	global $hesk_settings, $hesklang;
    global $trackingID;

	/* Print header */
	require_once(HESK_PATH . 'inc/header.inc.php');

	/* Print admin navigation */
	require_once(HESK_PATH . 'inc/show_admin_nav.inc.php');
	?>

    <div class="main__content categories">
        <div class="table-wrap">
            <?php
            /* This will handle error, success and notice messages */
            hesk_handle_messages();
            ?>
            <h3><?php echo $hesklang['view_existing']; ?></h3>
            <form action="admin_ticket.php" method="get" class="form">
                <div class="form-group">
                    <label for="find_ticket_track"><?php echo $hesklang['ticket_trackID']; ?></label>
                    <input id="find_ticket_track" class="form-control" type="text" name="track" maxlength="20" value="<?php echo $trackingID; ?>">
                </div>
                <div class="form-group">
                    <input type="submit" value="<?php echo $hesklang['view_ticket']; ?>" class="btn btn-full">
                    <input type="hidden" name="Refresh" value="<?php echo rand(10000,99999); ?>">
                </div>
            </form>
        </div>
    </div>

	<?php
	require_once(HESK_PATH . 'inc/footer.inc.php');
	exit();
} // End print_form()


function hesk_printTicketReplies() {
	global $hesklang, $hesk_settings, $result, $reply, $ticket;

	$i = $hesk_settings['new_top'] ? 0 : 1;

	if ($reply === false)
	{
		return $i;
	}

    $replies = array();
    $collapsed_replies = array();
    $displayed_replies = array();
	$last_staff_reply_index = -1;
	$i = 0;
	while ($reply = hesk_dbFetchAssoc($result)) {
	    $replies[] = $reply;
        if ($reply['staffid'] && ( ! $hesk_settings['new_top'] || $last_staff_reply_index === -1)) {
	        $last_staff_reply_index = $i;
        }
	    $i++;
    }

    // Hide ticket replies?
    $i = 0;
    foreach ($replies as $reply) {
        // Show the last staff reply and any subsequent customer replies
        if ($hesk_settings['hide_replies'] == -1) {
            if ($hesk_settings['new_top']) {
                if ($i <= $last_staff_reply_index) {
                    $displayed_replies[] = $reply;
                } else {
                    $collapsed_replies[] = $reply;
                }
            } else {
                if ($i < $last_staff_reply_index) {
                    $collapsed_replies[] = $reply;
                } else {
                    $displayed_replies[] = $reply;
                }
            }
        // Hide all replies except the last X
        } elseif ($hesk_settings['hide_replies'] > 0) {
            if ($hesk_settings['new_top']) {
                if ($i >= $hesk_settings['hide_replies']) {
                    $collapsed_replies[] = $reply;
                } else {
                    $displayed_replies[] = $reply;
                }
            } else {
                if ($i < ($ticket['replies'] - $hesk_settings['hide_replies'])) {
                    $collapsed_replies[] = $reply;
                } else {
                    $displayed_replies[] = $reply;
                }
            }
        // Never, always show all replies
        } else {
            $displayed_replies[] = $reply;
        }
        $i++;
    }

    $start_previous_replies = true;
    for ($j = 0; $j < count($collapsed_replies) && $hesk_settings['new_top'] == 0; $j++) {
        $reply = $collapsed_replies[$j];
        if ($start_previous_replies):
            $start_previous_replies = false;
            ?>
            <section class="ticket__replies">
                <div class="ticket__replies_link">
                    <span><?php echo $hesklang['show_previous_replies']; ?></span>
                    <b><?php echo count($collapsed_replies); ?></b>
                    <svg class="icon icon-chevron-down">
                        <use xlink:href="<?php echo HESK_PATH; ?>img/sprite.svg#icon-chevron-down"></use>
                    </svg>
                </div>
                <div class="ticket__replies_list">
            <?php
        endif;
        ?>
        <article class="ticket__body_block <?php echo $reply['staffid'] ? 'response' : ''; ?>">
            <div class="block--head">
                <div class="contact">
                    <?php echo $hesklang['reply_by']; ?>
                    <b><?php echo $reply['name']; ?></b>
                    &raquo;
                    <time class="timeago tooltip" datetime="<?php echo date("c", strtotime($reply['dt'])) ; ?>" title="<?php echo hesk_date($reply['dt'], true); ?>"><?php echo hesk_date($reply['dt'], true); ?></time>
                </div>
                <?php echo hesk_getAdminButtons(1, $i); ?>
            </div>
            <div class="block--description browser-default">
                <p><?php echo $reply['message_html']; ?></p>
            </div>
            <?php

            /* Attachments */
            hesk_listAttachments($reply['attachments'], $reply['id'], $i);

            /* Staff rating */
            if ($hesk_settings['rating'] && $reply['staffid']) {
                if ($reply['rating'] == 1) {
                    echo '<p class="rate">' . $hesklang['rnh'] . '</p>';
                } elseif ($reply['rating'] == 5) {
                    echo '<p class="rate">' . $hesklang['rh'] . '</p>';
                }
            }

            /* Show "unread reply" message? */
            if ($reply['staffid'] && !$reply['read']) {
                echo '<p class="rate">' . $hesklang['unread'] . '</p>';
            }

            ?>
        </article>
        <?php
        if (!$start_previous_replies && $j == count($collapsed_replies) - 1) {
            echo '</div>
            </section>';
        }
    }

    for ($j = 0; $j < count($displayed_replies); $j++) {
        $reply = $displayed_replies[$j];
        ?>
        <article class="ticket__body_block <?php echo $reply['staffid'] ? 'response' : ''; ?>">
            <div class="block--head">
                <div class="contact">
                    <?php echo $hesklang['reply_by']; ?>
                    <b><?php echo $reply['name']; ?></b>
                    &raquo;
                    <time class="timeago tooltip" datetime="<?php echo date("c", strtotime($reply['dt'])) ; ?>" title="<?php echo hesk_date($reply['dt'], true); ?>"><?php echo hesk_date($reply['dt'], true); ?></time>
                </div>
                <?php echo hesk_getAdminButtons(1,$i); ?>
            </div>
            <div class="block--description browser-default">
                <p><?php echo $reply['message_html']; ?></p>
            </div>
            <?php
            /* Attachments */
            hesk_listAttachments($reply['attachments'],$reply['id'],$i);

            /* Staff rating */
            if ($hesk_settings['rating'] && $reply['staffid'])
            {
                if ($reply['rating']==1)
                {
                    echo '<p class="rate">'.$hesklang['rnh'].'</p>';
                }
                elseif ($reply['rating']==5)
                {
                    echo '<p class="rate">'.$hesklang['rh'].'</p>';
                }
            }

            /* Show "unread reply" message? */
            if ($reply['staffid'] && ! $reply['read'])
            {
                echo '<p class="rate">'.$hesklang['unread'].'</p>';
            }
            ?>
        </article>
        <?php
    }

    $start_previous_replies = true;
    for ($j = 0; $j < count($collapsed_replies) && $hesk_settings['new_top']; $j++) {
        $reply = $collapsed_replies[$j];
        if ($start_previous_replies):
            $start_previous_replies = false;
            ?>
            <section class="ticket__replies">
                <div class="ticket__replies_link">
                    <span><?php echo $hesklang['show_previous_replies']; ?></span>
                    <b><?php echo count($collapsed_replies); ?></b>
                    <svg class="icon icon-chevron-down">
                        <use xlink:href="<?php echo HESK_PATH; ?>img/sprite.svg#icon-chevron-down"></use>
                    </svg>
                </div>
                <div class="ticket__replies_list">
            <?php
        endif;
        ?>
        <article class="ticket__body_block <?php echo $reply['staffid'] ? 'response' : ''; ?>">
        <div class="block--head">
            <div class="contact">
                <?php echo $hesklang['reply_by']; ?>
                <b><?php echo $reply['name']; ?></b>
                &raquo;
                <time class="timeago tooltip" datetime="<?php echo date("c", strtotime($reply['dt'])) ; ?>" title="<?php echo hesk_date($reply['dt'], true); ?>"><?php echo hesk_date($reply['dt'], true); ?></time>
            </div>
            <?php echo hesk_getAdminButtons(1, $i); ?>
        </div>
        <div class="block--description browser-default">
            <p><?php echo $reply['message_html']; ?></p>
        </div>
        <?php

        /* Attachments */
        hesk_listAttachments($reply['attachments'], $reply['id'], $i);

        /* Staff rating */
        if ($hesk_settings['rating'] && $reply['staffid']) {
            if ($reply['rating'] == 1) {
                echo '<p class="rate">' . $hesklang['rnh'] . '</p>';
            } elseif ($reply['rating'] == 5) {
                echo '<p class="rate">' . $hesklang['rh'] . '</p>';
            }
        }

        /* Show "unread reply" message? */
        if ($reply['staffid'] && !$reply['read']) {
            echo '<p class="rate">' . $hesklang['unread'] . '</p>';
        }

        ?>
        </article>
        <?php
        if (!$start_previous_replies && $j == count($collapsed_replies) - 1) {
            echo '</div>
            </section>';
        }
    }

    return $i;

} // End hesk_printTicketReplies()

function hesk_printReplyForm() {
	global $hesklang, $hesk_settings, $ticket, $admins, $can_options, $options, $can_assign_self, $can_resolve;

    // Force assigning a ticket before allowing to reply?
    if ($hesk_settings['require_owner'] && ! $ticket['owner'])
    {
        hesk_show_notice($hesklang['atbr'].($can_assign_self ? '<br /><br /><a href="assign_owner.php?track='.$ticket['trackid'].'&amp;owner='.$_SESSION['id'].'&amp;token='.hesk_token_echo(0).'&amp;unassigned=1">'.$hesklang['attm'].'</a>' : ''), $hesklang['owneed']);
        return '';
    }
?>

<?php
	//$checkVendorApproved = hesk_checkVendorApproved($_GET['track']);
	
	//if($checkVendorApproved == 0)
	//{
		$ticket_items = hesk_dbQuery("SELECT * FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."tickets_items` WHERE `ticket_id`='".hesk_dbEscape($_GET['track'])."' ");
                while ($titem=hesk_dbFetchAssoc($ticket_items))
                {			
					$checkVendorApproved = hesk_checkVendorApproved($_GET['track'],$titem['id']);
					if($checkVendorApproved == 0)
					{	
						$indexv = 1;
                		$vendors = hesk_dbQuery("SELECT * FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."vendors` WHERE `ticket_track_id`='".hesk_dbEscape($_GET['track'])."' and `item_id`=".$titem['id']);
               
				
						while ($vendor = hesk_dbFetchAssoc($vendors))
                		{
					
                ?>
<div class="panel panel-default">
	<div class="panel-heading">Vendor <?php echo $indexv; ?> 
    <a href="delete_vendor.php?track=<?php echo $_GET['track'];?>&item_id=<?php echo $vendor['id'];?>" class="btn" style="
    width: 76px !important;
    float: right;
    height: 27px;
    font-size: 10px !important; 
    min-width: 69px;
    height: 25px;
    background-color: #d33e3e;
    color: #fff;
    font-weight: 600;
    transition: all 100ms ease;
">Delete<div class="ripple--container"></div></a>

</div>
  <div class="panel-body">
       
	  <!-- <div class="col-sm-3 nopadding">
  <div class="form-group">Item<br>
    <input type="text" class="form-control" value="<?php echo hesk_getItemName($vendor['item_id'], $ticket['category'],$_GET['track']); ?>" placeholder="Item" disabled>
  </div>
</div> -->
	  
	  <div class="col-sm-3 nopadding">
  <div class="form-group">Name<br>
    <input type="text" class="form-control" id="description" name="description[]" value="<?php echo $vendor['vendor_name']; ?>" placeholder="Name" disabled>
  </div>
</div>
	  
	  <div class="col-sm-3 nopadding">
  <div class="form-group">Quantity<br>
    <input type="text" class="form-control" id="description" name="description[]" value="<?php echo $vendor['quantity']; ?>" placeholder="Quantity" disabled>
  </div>
</div>
	  
	  <div class="col-sm-3 nopadding">
  <div class="form-group">Unit<br>
    <input type="text" class="form-control" id="description" name="description[]" value="<?php echo $vendor['unit']; ?>" placeholder="Unit" disabled>
  </div>
</div>
	  
	  <div class="col-sm-3 nopadding">
  <div class="form-group">Rate<br>
    <input type="text" class="form-control" id="description" name="description[]" value="<?php echo $vendor['rate']; ?>" placeholder="Rate" disabled>
  </div>
</div>
	  
	  <div class="col-sm-3 nopadding">
  <div class="form-group">Amount<br>
    <input type="text" class="form-control" id="description" name="description[]" value="<?php echo $vendor['amount']; ?>" placeholder="Amount" disabled>
  </div>
</div>

  <!--  <div class="col-sm-3 nopadding">
  <div class="form-group">Description<br>
    <input type="text" class="form-control" id="quantity" name="quantity[]" value="<?php echo $vendor['message']; ?>" placeholder="Description" disabled>
  </div>
</div>-->
	  <?php if (hesk_checkPermission('can_approve_vendor',0)): ?>
	  <div class="col-sm-3 nopadding">
  <div class="form-group">Action<br>
	  <a href="approve_vendor.php?track=<?php echo $vendor['ticket_track_id']; ?>&vid=<?php echo $vendor['id']; ?>" class="form-control">Approve</a>
  </div>
</div>
<?php else: ?>
	   <div class="col-sm-3 nopadding">
  <div class="form-group">&nbsp;
  </div>
</div>
	   <?php
                endif;
                ?>

<div class="clear"></div>
  
  </div>
  
</div>

                <?php
                		$indexv++;
               			}
					}
					else
					{
						$indexv = 1;
						
               			$vendors = hesk_dbQuery("SELECT * FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."vendors` WHERE `ticket_track_id`='".hesk_dbEscape($_GET['track'])."' and `item_id`=".$titem['id']." and `approved`='1' ");
               
				
						while ($vendor = hesk_dbFetchAssoc($vendors))
                		{
					
                ?>
<div class="panel panel-default">
<div class="panel-heading">Vendor <?php echo $indexv; ?> 
    <a href="delete_vendor.php?track=<?php echo $_REQUEST['track']?>&item_id=<?php echo $vendor['item_id']; ?>" class="btn" style="
    width: 76px !important;
    float: right;
    height: 27px;
    font-size: 10px !important; 
    min-width: 69px;
    height: 25px;
    background-color: #d33e3e;
    color: #fff;
    font-weight: 600;
    transition: all 100ms ease;
">Delete<div class="ripple--container"></div></a>

</div>
  <div class="panel-body">
       
	 <!-- 
         <div class="col-sm-3 nopadding">
  <div class="form-group">Item<br>
    <input type="text" class="form-control" value="<?php echo hesk_getItemName($vendor['item_id'],$ticket['category'],$_GET['track']); ?>" placeholder="Item" disabled>
  </div>
</div> -->
	  
	  <div class="col-sm-3 nopadding">
  <div class="form-group">Name<br>
    <input type="text" class="form-control" id="description" name="description[]" value="<?php echo $vendor['vendor_name']; ?>" placeholder="Name" disabled>
  </div>
</div>
	  
	  <div class="col-sm-3 nopadding">
  <div class="form-group">Quantity<br>
    <input type="text" class="form-control" id="description" name="description[]" value="<?php echo $vendor['quantity']; ?>" placeholder="Quantity" disabled>
  </div>
</div>
	  
	  <div class="col-sm-3 nopadding">
  <div class="form-group">Unit<br>
    <input type="text" class="form-control" id="description" name="description[]" value="<?php echo $vendor['unit']; ?>" placeholder="Unit" disabled>
  </div>
</div>
	  
	  <div class="col-sm-3 nopadding">
  <div class="form-group">Rate<br>
    <input type="text" class="form-control" id="description" name="description[]" value="<?php echo $vendor['rate']; ?>" placeholder="Rate" disabled>
  </div>
</div>
	  
	  <div class="col-sm-3 nopadding">
  <div class="form-group">Amount<br>
    <input type="text" class="form-control" id="description" name="description[]" value="<?php echo $vendor['amount']; ?>" placeholder="Amount" disabled>
  </div>
</div>
<!-- 
<div class="col-sm-3 nopadding">
  <div class="form-group">Description<br>
    <input type="text" class="form-control" id="quantity" name="quantity[]" value="<?php echo $vendor['message']; ?>" placeholder="Description" disabled>
  </div>
</div> -->
	  
	  <div class="col-sm-3 nopadding">
  <div class="form-group">Action<br>
	  <font color="green">Approved</font>
  </div>
</div>


<div class="clear"></div>
  
  </div>
  
</div>

                <?php
                		$indexv++;
                		}
					}
				}
	
	if($ticket['category'] == 3){	
		$indexv2 = 1;
		$checkVendorApproved2 = hesk_checkVendorApproved($_GET['track'],'1');
		if($checkVendorApproved2 == 0){
        $vendors = hesk_dbQuery("SELECT * FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."vendors` WHERE `ticket_track_id`='".hesk_dbEscape($_GET['track'])."' and `item_id`='1' ");
               
				
			while ($vendor = hesk_dbFetchAssoc($vendors))
            {
					
                ?>
<div class="panel panel-default">
	<div class="panel-heading">Vendor <?php echo $indexv2; ?></div>
  <div class="panel-body">
       
	  <div class="col-sm-3 nopadding">
  <div class="form-group">Item<br>
    <input type="text" class="form-control" value="<?php echo hesk_getItemName($vendor['item_id'],$ticket['category'],$_GET['track']); ?>" placeholder="Item" disabled>
  </div>
</div>
	  
	  <div class="col-sm-3 nopadding">
  <div class="form-group">Name<br>
    <input type="text" class="form-control" id="description" name="description[]" value="<?php echo $vendor['vendor_name']; ?>" placeholder="Name" disabled>
  </div>
</div>
	  
	  <div class="col-sm-3 nopadding">
  <div class="form-group">Quantity<br>
    <input type="text" class="form-control" id="description" name="description[]" value="<?php echo $vendor['quantity']; ?>" placeholder="Quantity" disabled>
  </div>
</div>
	  
	  <div class="col-sm-3 nopadding">
  <div class="form-group">Unit<br>
    <input type="text" class="form-control" id="description" name="description[]" value="<?php echo $vendor['unit']; ?>" placeholder="Unit" disabled>
  </div>
</div>
	  
	  <div class="col-sm-3 nopadding">
  <div class="form-group">Rate<br>
    <input type="text" class="form-control" id="description" name="description[]" value="<?php echo $vendor['rate']; ?>" placeholder="Rate" disabled>
  </div>
</div>
	  
	  <div class="col-sm-3 nopadding">
  <div class="form-group">Amount<br>
    <input type="text" class="form-control" id="description" name="description[]" value="<?php echo $vendor['amount']; ?>" placeholder="Amount" disabled>
  </div>
</div>

<div class="col-sm-3 nopadding">
  <div class="form-group">Description<br>
    <input type="text" class="form-control" id="quantity" name="quantity[]" value="<?php echo $vendor['message']; ?>" placeholder="Description" disabled>
  </div>
</div>
	  
	 <?php if (hesk_checkPermission('can_approve_vendor',0)): ?>
	  <div class="col-sm-3 nopadding">
  <div class="form-group">Action<br>
	  <a href="approve_vendor.php?track=<?php echo $vendor['ticket_track_id']; ?>&vid=<?php echo $vendor['id']; ?>" class="form-control">Approve</a>
  </div>
</div>
<?php else: ?>
	   <div class="col-sm-3 nopadding">
  <div class="form-group">&nbsp;
  </div>
</div>
	   <?php
                endif;
                ?>


<div class="clear"></div>
  
  </div>
  
</div>

                <?php
                $indexv++;
                }
					}
		else
		{
					$vendors = hesk_dbQuery("SELECT * FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."vendors` WHERE `ticket_track_id`='".hesk_dbEscape($_GET['track'])."' and `item_id`='1' and `approved`='1' ");
               
				
				while ($vendor = hesk_dbFetchAssoc($vendors))
                {
					?>
		<div class="panel panel-default">
	<div class="panel-heading">Vendor <?php echo $indexv; ?></div>
  <div class="panel-body">
       
	  <div class="col-sm-3 nopadding">
  <div class="form-group">Item<br>
    <input type="text" class="form-control" value="<?php echo hesk_getItemName($vendor['item_id'], $ticket['category'],$_GET['track']); ?>" placeholder="Item" disabled>
  </div>
</div>
	  
	  <div class="col-sm-3 nopadding">
  <div class="form-group">Name<br>
    <input type="text" class="form-control" id="description" name="description[]" value="<?php echo $vendor['vendor_name']; ?>" placeholder="Name" disabled>
  </div>
</div>
	  
	  <div class="col-sm-3 nopadding">
  <div class="form-group">Quantity<br>
    <input type="text" class="form-control" id="description" name="description[]" value="<?php echo $vendor['quantity']; ?>" placeholder="Quantity" disabled>
  </div>
</div>
	  
	  <div class="col-sm-3 nopadding">
  <div class="form-group">Unit<br>
    <input type="text" class="form-control" id="description" name="description[]" value="<?php echo $vendor['unit']; ?>" placeholder="Unit" disabled>
  </div>
</div>
	  
	  <div class="col-sm-3 nopadding">
  <div class="form-group">Rate<br>
    <input type="text" class="form-control" id="description" name="description[]" value="<?php echo $vendor['rate']; ?>" placeholder="Rate" disabled>
  </div>
</div>
	  
	  <div class="col-sm-3 nopadding">
  <div class="form-group">Amount<br>
    <input type="text" class="form-control" id="description" name="description[]" value="<?php echo $vendor['amount']; ?>" placeholder="Amount" disabled>
  </div>
</div>

<div class="col-sm-3 nopadding">
  <div class="form-group">Description<br>
    <input type="text" class="form-control" id="quantity" name="quantity[]" value="<?php echo $vendor['message']; ?>" placeholder="Description" disabled>
  </div>
</div>
	  
	  <div class="col-sm-3 nopadding">
  <div class="form-group">Action<br>
	  <font color="green">Approved</font>
  </div>
</div>


<div class="clear"></div>
  
  </div>
  
</div>
		<?php } }
	}
	//else
	//{		
				
		/*$ticket_items = hesk_dbQuery("SELECT * FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."tickets_items` WHERE `ticket_id`='".hesk_dbEscape($_GET['track'])."' ");
                while ($titem=hesk_dbFetchAssoc($ticket_items))
                {		
		$indexv = 1;
                $vendors = hesk_dbQuery("SELECT * FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."vendors` WHERE `ticket_track_id`='".hesk_dbEscape($_GET['track'])."' and `item_id`=".$titem['id']." and `approved`='1' ");
                while ($vendor = hesk_dbFetchAssoc($vendors))
                {*/
                ?>
<!--<div class="panel panel-default">
	<div class="panel-heading">Vendor <?php //echo $indexv; ?></div>
  <div class="panel-body">
       
	  <div class="col-sm-3 nopadding">
  <div class="form-group">Item<br>
    <input type="text" class="form-control" value="<?php //echo hesk_getItemName($vendor['item_id']); ?>" placeholder="Item" disabled>
  </div>
</div>
	  
	  <div class="col-sm-3 nopadding">
  <div class="form-group">Name<br>
    <input type="text" class="form-control" id="description" name="description[]" value="<?php //echo $vendor['vendor_name']; ?>" placeholder="Name" disabled>
  </div>
</div>
	  
	  <div class="col-sm-3 nopadding">
  <div class="form-group">Quantity<br>
    <input type="text" class="form-control" id="description" name="description[]" value="<?php //echo $vendor['quantity']; ?>" placeholder="Quantity" disabled>
  </div>
</div>
	  
	  <div class="col-sm-3 nopadding">
  <div class="form-group">Unit<br>
    <input type="text" class="form-control" id="description" name="description[]" value="<?php //echo $vendor['unit']; ?>" placeholder="Unit" disabled>
  </div>
</div>
	  
	  <div class="col-sm-3 nopadding">
  <div class="form-group">Rate<br>
    <input type="text" class="form-control" id="description" name="description[]" value="<?php //echo $vendor['rate']; ?>" placeholder="Rate" disabled>
  </div>
</div>
	  
	  <div class="col-sm-3 nopadding">
  <div class="form-group">Amount<br>
    <input type="text" class="form-control" id="description" name="description[]" value="<?php //echo $vendor['amount']; ?>" placeholder="Amount" disabled>
  </div>
</div>

<div class="col-sm-3 nopadding">
  <div class="form-group">Description<br>
    <input type="text" class="form-control" id="quantity" name="quantity[]" value="<?php // echo $vendor['message']; ?>" placeholder="Description" disabled>
  </div>
</div>
	  
	  <div class="col-sm-3 nopadding" >
  <div class="form-group"><br>
	  <a href="#" class="form-control"><font color="green">Approved</font></a>
  </div>
</div>


<div class="clear"></div>
  
  </div>
  
</div>-->

                <?php
                //$indexv++;
                //}
				//}
	//}	
	?>
<!-- START REPLY FORM -->
<article class="ticket__body_block">
    <form method="post" class="form" action="admin_reply_ticket.php" enctype="multipart/form-data" name="form1" onsubmit="force_stop();return true;">
        <?php
        /* Ticket assigned to someone else? */
        if ($ticket['owner'] && $ticket['owner'] != $_SESSION['id'] && isset($admins[$ticket['owner']])) {
            hesk_show_notice($hesklang['nyt'] . ' ' . $admins[$ticket['owner']]);
        }

        /* Ticket locked? */
        if ($ticket['locked']) {
            hesk_show_notice($hesklang['tislock']);
        }

        if ($hesk_settings['time_worked'] && strlen($can_options)) {
            ?>
            <div class="time-and-canned">
            <?php
        }
        // Track time worked?
        if ($hesk_settings['time_worked']) {
            ?>
            <section class="block--timer">
                <span>
                    <label for="time_worked">
                        <?php echo $hesklang['ts']; ?>:
                    </label>
                </span>
                <div class="form-group short" style="margin-left: 8px; margin-bottom: 0">
                    <input type="text" class="form-control short" name="time_worked" id="time_worked" size="10" value="<?php echo ( isset($_SESSION['time_worked']) ? hesk_getTime($_SESSION['time_worked']) : '00:00:00'); ?>" autocomplete="off">
                </div>

                <a href="javascript:" class="tooltip" id="pause_btn" title="<?php echo $hesklang['start']; ?>">
                    <svg class="icon icon-pause">
                        <use xlink:href="<?php echo HESK_PATH; ?>img/sprite.svg#icon-pause"></use>
                    </svg>
                </a>
                <a href="javascript:" class="tooltip" id="reset_btn" title="<?php echo $hesklang['reset']; ?>">
                    <svg class="icon icon-refresh">
                        <use xlink:href="<?php echo HESK_PATH; ?>img/sprite.svg#icon-refresh"></use>
                    </svg>
                </a>
                <script>
                    $('#pause_btn').click(function() {
                        ss();
                        updatePauseButton();
                    });

                    $('#reset_btn').click(function() {
                        $('#pause_btn').find('svg').addClass('playing');
                        r();
                    });

                    function updatePauseButton() {
                        if (!timer_running()) {
                            $('#pause_btn').find('svg').addClass('playing');
                        } else {
                            $('#pause_btn').find('svg').removeClass('playing');
                        }
                    }

                    $(document).ready(function() {
                        setTimeout(updatePauseButton, 1000);
                    });

                    $('#notesform').submit(function() {
                         $('#time_worked_notes').val($('#time_worked').val());
                    });

                    <?php if ($hesk_settings['new_top'] && $ticket['replies']): ?>
                    $('#notesformTop').submit(function() {
                         $('#time_worked_notesTop').val($('#time_worked').val());
                    });
                    <?php endif; ?>
                </script>
            </section>
            <?php
        }

        /* Do we have any canned responses? */
        if (strlen($can_options))
        {
            ?>
        <section class="block--timer canned-options">
            <div class="canned-header">
                <?php echo $hesklang['saved_replies']; ?>
            </div>
            <div class="options" style="text-align: left">
                <div>
                    <div class="radio-custom">
                        <input type="radio" name="mode" id="modeadd"
                               value="1" checked>
                        <label for="modeadd">
                            <?php echo $hesklang['madd']; ?>
                        </label>
                    </div>
                    <div class="radio-custom">
                        <input type="radio" name="mode" id="moderep"
                               value="0">
                        <label for="moderep">
                            <?php echo $hesklang['mrep']; ?>
                        </label>
                    </div>
                </div>
                <div class="form-group">
                    <label><?php echo $hesklang['select_saved']; ?></label>
                        <select name="saved_replies" id="saved_replies" onchange="setMessage(this.value)">
                            <option value="0"> - <?php echo $hesklang['select_empty']; ?> - </option>
                            <?php echo $can_options; ?>
                        </select>
                        <script>
                            $('#saved_replies').selectize();
                        </script>
                </div>
            </div>
        </section>
            <?php
        }

        if ($hesk_settings['time_worked'] && strlen($can_options)) {
        ?>
            </div>
                <?php
                }
        ?>
				<div class="block--message" id="message-block">
		
               <textarea name="message" id="message" placeholder="<?php echo $hesklang['type_your_message']; ?>"><?php

                    // Do we have any message stored in session?
                    if ( isset($_SESSION['ticket_message']) )
                    {
                        echo stripslashes( hesk_input( $_SESSION['ticket_message'] ) );
                    }
                    // Perhaps a message stored in reply drafts?
                    else
                    {
                        $db_column = $hesk_settings['staff_ticket_formatting'] == 2 ? 'message_html' : 'message';
                        $res = hesk_dbQuery("SELECT `{$db_column}` FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."reply_drafts` WHERE `owner`=".intval($_SESSION['id'])." AND `ticket`=".intval($ticket['id'])." LIMIT 1");
                        if (hesk_dbNumRows($res) == 1)
                        {
                            echo $db_column === 'message_html' ? htmlspecialchars(hesk_dbResult($res)) : hesk_dbResult($res);
                        }
                    }

                ?></textarea>
            </div> 

        <?php
        if ($hesk_settings['staff_ticket_formatting'] == 2) {
            hesk_tinymce_init('#message', 'hesk_save_draft_async');
        }

        /* attachments */
        if ($hesk_settings['attachments']['use'])
        {
            require_once(HESK_PATH . 'inc/attachments.inc.php');
            ?>
            <div class="attachments">
                <div class="block--attach">
                    <svg class="icon icon-attach">
                        <use xlink:href="<?php echo HESK_PATH; ?>img/sprite.svg#icon-attach"></use>
                    </svg>
                    <div>
                        <?php echo $hesklang['attachments'] . ':<br>'; ?>
                    </div>
                </div>
                <?php
                build_dropzone_markup(true);
                display_dropzone_field(HESK_PATH . 'upload_attachment.php', true);
                dropzone_display_existing_files(hesk_SESSION_array('ar_attachments'));
                ?>
            </div>
        <?php
        }
        ?>

        <section class="block--checkboxs">
            <?php
            if ($ticket['owner'] != $_SESSION['id'] && $can_assign_self)
            {
                echo '<div class="checkbox-custom">';
                if (empty($ticket['owner']))
                {
                    echo '<input type="checkbox" id="assign_self" name="assign_self" value="1" checked="checked">';
                }
                else
                {
                    echo '<input type="checkbox" id="assign_self" name="assign_self" value="1">';
                }
                echo '<label for="assign_self">'.$hesklang['asss2'].'</label>';
                echo '</div>';
            }
            ?>

         <input type="hidden"  id="signature" name="signature" value="1" checked="checked">
              
            <!-- <div class="checkbox-custom">
                  <label for="signature">
                    <?php //echo $hesklang['attach_sign']; ?>
                    (<a class="link" href="profile.php"><?php //echo $hesklang['profile_settings']; ?></a>)
                </label>
            </div> -->

            <div class="checkbox-custom">
                <input type="checkbox" id="set_priority" name="set_priority" value="1">
                <label for="set_priority"><?php echo $hesklang['change_priority']; ?></label>

                <div class="dropdown-select center out-close priority" data-value="low">
                    <select id="replypriority" name="priority">
                        <?php echo implode('',$options); ?>
                    </select>
                </div>
            </div>
             <input type="hidden" id="no_notify" name="no_notify" value="0" <?php echo $_SESSION['notify_customer_reply'] ? '' : 'checked'; ?>>
              <!--
            <div class="checkbox-custom">
                  <label for="no_notify"><?php //echo $hesklang['dsen']; ?></label>
            </div> -->
        </section>
        <section class="block--submit">
            <input type="hidden" name="orig_id" value="<?php echo $ticket['id']; ?>">
            <input type="hidden" name="token" value="<?php hesk_token_echo(); ?>">
			<?php 
	
			if($_SESSION['usertype'] == 'employee') {
			?>
            <input class="btn btn-full" ripple="ripple" type="submit" value="<?php echo $hesklang['submit_reply']; ?>">
            <?php
			}	
			?>
			&nbsp;
            <!--<input class="btn btn-border" ripple="ripple" type="submit" name="save_reply" value="<?php echo $hesklang['sacl']; ?>">-->
            <?php
            // If ticket is not locked, show additional submit options
            if ( ! $ticket['locked']) {
				if($_SESSION['usertype'] != 'employee') {
			?>
                <input type="hidden" id="submit_as_name" value="1" name="">
                <div class="submit-us dropdown-select out-close" data-value="" id="submit-as-div">
                <?php 
                        //echo "<pre>";
                        //print_r();

                       // $hesk_settings['statuses']=   array_swap($hesk_settings['statuses'],0,7);
                       
                        ?>
                <select onchange="document.getElementById('submit_as_name').name = this.value;this.form.submit()">

                         <option value="" selected><?php echo rtrim($hesklang['submit_as'], ':'); ?></option>
                         <?php echo  '<option value="submit_as-7">'.$hesklang['submit_as'].' '.$hesk_settings['statuses'][7]['name'].'</option>'; ?>
                       
                         <option value="submit_as_customer"><?php echo $hesklang['sasc']; ?></option>
                        <?php
                        $echo_options = '';
                       
                        foreach ($hesk_settings['statuses'] as $k => $v)
                        {
                            if ($k == 0 || $k == 1 || $k == 4 || $k == 5 || $k >= 6)
                            {
                                if ($k !== 7)
                                {
                                    $style = isset($v['color']) ? ' style="color:'.$v['color'].'"' : '';
                                    $echo_options .= '<option value="submit_as-'.$k.'"'.$style.'>'.$hesklang['submit_as'].' '.$v['name'].'</option>';
                                }
                            }
                            else if ($k == 3)
                            {
                                if ($can_resolve)
                                {
                                    echo '<option value="submit_as-'.$k.'">'.$hesklang['submit_as'].' '.$v['name'].'</option>';
                                }
                            }
                        }
                        echo $echo_options;
                        ?>
                    </select>
                </div>
                <?php
				}
            }
            ?>

        </section>
    </form>
</article>

<script>
var draft_message = '';
var previous_draft_message = '';

function set_vals(trackid,itemid,cardname){
alert(trackid);

}




function debug_to_console(msg) {
    <?php if ($hesk_settings['debug_mode']): ?>
    console.log(msg);
    <?php endif; ?>
}

function hesk_save_draft_async() {
    // Get the new message from the rich text editor or textbox
    <?php if ($hesk_settings['staff_ticket_formatting'] == 2): ?>
        draft_message = tinymce.get("message").getContent('');
    <?php else: ?>
        draft_message = $('#message').val();
    <?php endif; ?>

    // Only proceed if the message has changed
    if (draft_message == previous_draft_message) {
        debug_to_console("Message did not change");
        return true;
    }

    $.ajax({
        type: "POST",
        url: "save_ticket_draft_async.php",
        data:{orig_id: <?php echo $ticket['id']; ?>, message: draft_message},
        success: function(result, status){
            previous_draft_message = draft_message;
            debug_to_console("Request result: " + result + " " + status);
        },
        error: function(xhr, status, error) {
            debug_to_console("Ajax Error " + xhr + " " + status + " " + error)
        }
    });
}

<?php if ($hesk_settings['staff_ticket_formatting'] != 2): ?>
var typingTimer;
var doneTypingInterval = 3000;

$(document).ready(function() {
    $('#message').on('input', function() {
        clearTimeout(typingTimer);
        typingTimer = setTimeout(hesk_save_draft_async, doneTypingInterval);
    });
});
<?php endif; ?>
</script>

<!-- END REPLY FORM -->
<?php
} // End hesk_printReplyForm()


function hesk_printCanned()
{
	global $hesklang, $hesk_settings, $can_reply, $ticket, $admins, $category;

	/* Can user reply to tickets? */
	if ( ! $can_reply)
    {
    	return '';
    }

	/* Get canned replies from the database */
	$res = hesk_dbQuery("SELECT * FROM `".hesk_dbEscape($hesk_settings['db_pfix'])."std_replies` ORDER BY `reply_order` ASC");

	/* If no canned replies return empty */
    if ( ! hesk_dbNumRows($res) )
    {
    	return '';
    }

	/* We do have some replies, print the required Javascript and select field options */
	$can_options = '';
	?>
	<script language="javascript" type="text/javascript"><!--
    // -->
    var myMsgTxt = new Array();
	myMsgTxt[0]='';

	<?php
	while ($mysaved = hesk_dbFetchAssoc($res))
	{
        $can_options .= '<option value="' . $mysaved['id'] . '">' . $mysaved['title']. "</option>\n";

        $message_text = $hesk_settings['staff_ticket_formatting'] == 2 ? $mysaved['message_html'] : $mysaved['message'];

        echo 'myMsgTxt['.$mysaved['id'].']=\''.preg_replace("/\r?\n|\r/","\\r\\n' + \r\n'", addslashes($message_text))."';\n";
	}

	?>

	function setMessage(msgid)
    {
		var myMsg=myMsgTxt[msgid];

        if (myMsg == '')
        {
            if (document.form1.mode[1].checked)
            {
            <?php if ($hesk_settings['staff_ticket_formatting'] == 2): ?>
                tinymce.get("message").setContent('');
            <?php else: ?>
                document.getElementById('message').value = '';
            <?php endif; ?>
                $('.ticket .block--message .placeholder').click();
                return true;
            }
            return true;
        }

        // replace plain texttext
		myMsg = myMsg.replace(/%%HESK_ID%%/g, '<?php echo hesk_jsString($ticket['id']); ?>');
		myMsg = myMsg.replace(/%%HESK_TRACKID%%/g, '<?php echo hesk_jsString($ticket['trackid']); ?>');
		myMsg = myMsg.replace(/%%HESK_TRACK_ID%%/g, '<?php echo hesk_jsString($ticket['trackid']); ?>');
		myMsg = myMsg.replace(/%%HESK_NAME%%/g, '<?php echo hesk_jsString($ticket['name']); ?>');
        myMsg = myMsg.replace(/%%HESK_FIRST_NAME%%/g, '<?php echo hesk_jsString(hesk_full_name_to_first_name($ticket['name'])); ?>');
		myMsg = myMsg.replace(/%%HESK_EMAIL%%/g, '<?php echo hesk_jsString($ticket['email']); ?>');
		myMsg = myMsg.replace(/%%HESK_OWNER%%/g, '<?php echo hesk_jsString( isset($admins[$ticket['owner']]) ? $admins[$ticket['owner']] : ''); ?>');
        myMsg = myMsg.replace(/%%HESK_CATEGORY%%/g, '<?php echo hesk_jsString( isset($category['name']) ? $category['name'] : ''); ?>');
        myMsg = myMsg.replace(/%%HESK_DUE_DATE%%/g, '<?php echo hesk_jsString(hesk_format_due_date($ticket['due_date'])); ?>');

        // replace URL-encoded text
        myMsg = myMsg.replace(/%25%25HESK_ID%25%25/g, encodeURIComponent('<?php echo hesk_jsString($ticket['id']); ?>'));
        myMsg = myMsg.replace(/%25%25HESK_TRACKID%25%25/g, encodeURIComponent('<?php echo hesk_jsString($ticket['trackid']); ?>'));
        myMsg = myMsg.replace(/%25%25HESK_TRACK_ID%25%25/g, encodeURIComponent('<?php echo hesk_jsString($ticket['trackid']); ?>'));
        myMsg = myMsg.replace(/%25%25HESK_NAME%25%25/g, encodeURIComponent('<?php echo hesk_jsString($ticket['name']); ?>'));
        myMsg = myMsg.replace(/%25%25HESK_FIRST_NAME%25%25/g, encodeURIComponent('<?php echo hesk_jsString(hesk_full_name_to_first_name($ticket['name'])); ?>'));
        myMsg = myMsg.replace(/%25%25HESK_EMAIL%25%25/g, encodeURIComponent('<?php echo hesk_jsString($ticket['email']); ?>'));
        myMsg = myMsg.replace(/%25%25HESK_OWNER%25%25/g, encodeURIComponent('<?php echo hesk_jsString( isset($admins[$ticket['owner']]) ? $admins[$ticket['owner']] : ''); ?>'));
        myMsg = myMsg.replace(/%25%25HESK_CATEGORY%25%25/g, encodeURIComponent('<?php echo hesk_jsString( isset($category['name']) ? $category['name'] : ''); ?>'));
        myMsg = myMsg.replace(/%25%25HESK_DUE_DATE%25%25/g, encodeURIComponent('<?php echo hesk_jsString(hesk_format_due_date($ticket['due_date'])); ?>'));

		<?php
        for ($i=1; $i<=50; $i++)
		{
            // replace plain text
        	echo 'myMsg = myMsg.replace(/%%HESK_custom'.$i.'%%/g, \''.hesk_jsString($ticket['custom'.$i]).'\');';

            // replace URL-encoded text
            echo 'myMsg = myMsg.replace(/%25%25HESK_custom'.$i.'%25%25/g, encodeURIComponent(\''.hesk_jsString($ticket['custom'.$i]).'\'));';
		}
		?>

	
        if (document.getElementById) {
            if (document.getElementById('moderep').checked) {
            <?php if ($hesk_settings['staff_ticket_formatting'] == 2): ?>
                tinymce.get("message").setContent('');
                tinymce.get("message").execCommand('mceInsertRawHTML', false, myMsg);
            <?php else: ?>
                document.getElementById('message-block').innerHTML = '<textarea name="message" id="message" placeholder="<?php echo $hesklang['type_your_message']; ?>">' + myMsg + '</textarea>';
            <?php endif; ?>
            } else {
            <?php if ($hesk_settings['staff_ticket_formatting'] == 2): ?>
                var oldMsg = tinymce.get("message").getContent();
                tinymce.get("message").setContent('');
                tinymce.get("message").execCommand('mceInsertRawHTML', false, oldMsg + myMsg);
            <?php else: ?>
                var oldMsg = escapeHtml(document.getElementById('message').value);
                document.getElementById('message-block').innerHTML = '<textarea name="message" id="message" placeholder="<?php echo $hesklang['type_your_message']; ?>">' + oldMsg + myMsg + '</textarea>';
            <?php endif; ?>
            }
            $('.ticket .block--message .placeholder').click();
	    } else {
            if (document.form1.mode[0].checked) {
                document.form1.message.value = myMsg;
            } else {
                var oldMsg = document.form1.message.vendorvalue;
                document.form1.message.value = oldMsg + myMsg;
            }
	    }
	}
		

		
	//-->
	</script>
    <?php

    /* Return options for select box */
    return $can_options;

} // End hesk_printCanned()
?>