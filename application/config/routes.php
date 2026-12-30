<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/*
| -------------------------------------------------------------------------
| URI ROUTING
| -------------------------------------------------------------------------
| This file lets you re-map URI requests to specific controller functions.
|
| Typically there is a one-to-one relationship between a URL string
| and its corresponding controller class/method. The segments in a
| URL normally follow this pattern:
|
|	example.com/class/method/id/
|
| In some instances, however, you may want to remap this relationship
| so that a different class/function is called than the one
| corresponding to the URL.
|
| Please see the user guide for complete details:
|
|	https://codeigniter.com/userguide3/general/routing.html
|
| -------------------------------------------------------------------------
| RESERVED ROUTES
| -------------------------------------------------------------------------
|
| There are three reserved routes:
|
|	$route['default_controller'] = 'welcome';
|
| This route indicates which controller class should be loaded if the
| URI contains no data. In the above example, the "welcome" class
| would be loaded.
|
|	$route['404_override'] = 'errors/page_missing';
|
| This route will tell the Router which controller/method to use if those
| provided in the URL cannot be matched to a valid route.
|
|	$route['translate_uri_dashes'] = FALSE;
|
| This is not exactly a route, but allows you to automatically route
| controller and method names that contain dashes. '-' isn't a valid
| class or method name character, so it requires translation.
| When you set this option to TRUE, it will replace ALL dashes in the
| controller and method URI segments.
|
| Examples:	my-controller/index	-> my_controller/index
|		my-controller/my-method	-> my_controller/my_method
*/
$route['default_controller'] = 'fms';

// Expense routes
$route['expenses'] = 'fms/expenses';
$route['newExpense'] = 'fms/newExpense';
$route['saveExpense'] = 'fms/saveExpense';
$route['approveExpense/(:num)'] = 'fms/approveExpense/$1';
$route['rejectExpense/(:num)'] = 'fms/rejectExpense/$1';
$route['generateReport'] = 'fms/generateReport';
$route['generateTimesheetReport'] = 'fms/generateTimesheetReport';
$route['expenseFile/(:num)'] = 'fms/expenseFile/$1';
$route['reportFile/([a-f0-9]{32})'] = 'fms/reportFile/$1';
$route['mySignature'] = 'fms/mySignature';
$route['updateMySignature'] = 'fms/updateMySignature';
$route['timesheetSignature/(:num)'] = 'fms/timesheetSignature/$1';

// Timesheet routes
$route['timesheets'] = 'fms/timesheets';
$route['newTimesheet'] = 'fms/newTimesheet';
$route['saveTimesheet'] = 'fms/saveTimesheet';
$route['parseTimesheetExcel'] = 'fms/parseTimesheetExcel';
$route['viewTimesheet/(:num)'] = 'fms/viewTimesheet/$1';
$route['editTimesheet/(:num)'] = 'fms/editTimesheet/$1';
$route['updateTimesheet/(:num)'] = 'fms/updateTimesheet/$1';
$route['deleteTimesheet/(:num)'] = 'fms/deleteTimesheet/$1';
$route['downloadTimesheetPDF/(:num)'] = 'fms/downloadTimesheetPDF/$1';
$route['uploadTimesheetSignature'] = 'fms/uploadTimesheetSignature';
$route['approveTimesheet/(:num)'] = 'fms/approveTimesheet/$1';
$route['approveTimesheets'] = 'fms/approveTimesheets';
$route['personTimesheets/(:num)'] = 'fms/personTimesheets/$1';
$route['personTimesheetsPDF/(:num)'] = 'fms/personTimesheetsPDF/$1';
$route['rejectTimesheet/(:num)'] = 'fms/rejectTimesheet/$1';

// Monthly Reports routes
$route['monthlyReports'] = 'fms/monthlyReports';
$route['viewMonthlyReport/(:num)'] = 'fms/viewMonthlyReport/$1';
$route['generateMonthlyReport'] = 'fms/generateMonthlyReport';
$route['generateMonthlyReport/(:num)/(:num)/(:num)'] = 'fms/generateMonthlyReport/$1/$2/$3';
$route['submitMonthlyReport/(:num)'] = 'fms/submitMonthlyReport/$1';
$route['approveMonthlyReport/(:num)'] = 'fms/approveMonthlyReport/$1';
$route['rejectMonthlyReport/(:num)'] = 'fms/rejectMonthlyReport/$1';

// User management routes
$route['users'] = 'fms/users';
$route['newUser'] = 'fms/newUser';
$route['saveUser'] = 'fms/saveUser';
$route['editUser/(:num)'] = 'fms/editUser/$1';
$route['updateUser/(:num)'] = 'fms/updateUser/$1';
$route['deleteUser/(:num)'] = 'fms/deleteUser/$1';

// Staff routes
$route['newStaff'] = 'fms/newStaff';
$route['saveStaff'] = 'fms/saveStaff';
$route['editStaff/(:num)'] = 'fms/editStaff/$1';
$route['updateStaff/(:num)'] = 'fms/updateStaff/$1';
$route['deleteStaff/(:num)'] = 'fms/deleteStaff/$1';

// Settings routes
$route['reportSignatures'] = 'fms/reportSignatures'; // old page: now Settings > My Signature

// Profile routes
$route['profile']         = 'fms/profile';
$route['updateProfile']   = 'fms/updateProfile';
$route['updatePassword']  = 'fms/updatePassword';

// RP data cleanup (one-off, Super Admin only; remove with Rp_cleanup.php after use)
$route['rpCleanup']                  = 'rp_cleanup/index';
$route['rpCleanup/execute']          = 'rp_cleanup/execute';
$route['rpCleanup/backup/(:any)']    = 'rp_cleanup/backup/$1';

// User settings routes
$route['settings']                     = 'fms/settings';
$route['updateNotificationPreference'] = 'fms/updateNotificationPreference';

// Other File Comments routes
$route['addFileComment']                    = 'fms/addFileComment';
$route['deleteFileComment/(:num)']          = 'fms/deleteFileComment/$1';
$route['getFileComments/(:num)']            = 'fms/getFileComments/$1';

// Other Files routes
$route['otherFiles']                        = 'fms/otherFiles';
$route['otherFilesWP/(:num)']               = 'fms/otherFilesWP/$1';
$route['uploadOtherFile']                   = 'fms/uploadOtherFile';
$route['getFileVersions/(:num)']            = 'fms/getFileVersions/$1';
$route['downloadOtherFileVersion/(:num)']   = 'fms/downloadOtherFileVersion/$1';
$route['deleteOtherFile/(:num)']            = 'fms/deleteOtherFile/$1';

// Forex rate lookup (AJAX)
$route['getForexRate'] = 'fms/getForexRate';

// Forex Exchange routes
$route['forexExchange']              = 'fms/forexExchange';
$route['saveForexRate']              = 'fms/saveForexRate';
$route['uploadForexExcel']           = 'fms/uploadForexExcel';
$route['deleteForexRate/(:num)']     = 'fms/deleteForexRate/$1';
$route['downloadForexTemplate']      = 'fms/downloadForexTemplate';

// Logout
$route['logout'] = 'fms/logout';

// Project Deliverables (private: Super Admins and the people they share a deliverable with)
$route['deliverables']                          = 'deliverables/index';
$route['deliverables/file/(:num)']              = 'deliverables/file/$1';
$route['deliverables/zip/(D[0-9.]+)']           = 'deliverables/zip/$1';
$route['deliverables/upload']                   = 'deliverables/upload';
$route['deliverables/deleteFiles']              = 'deliverables/deleteFiles';
$route['deliverables/save']                     = 'deliverables/save';
$route['deliverables/grant']                    = 'deliverables/grant';
$route['deliverables/createViewer']             = 'deliverables/createViewer';
$route['deliverables/revoke']                   = 'deliverables/revoke';
$route['deliverables/accountStatus']            = 'deliverables/accountStatus';
$route['deliverables/viewerPassword']           = 'deliverables/viewerPassword';
$route['deliverables/(D[0-9.]+)']               = 'deliverables/view/$1';

// Forgot password
$route['forgotPassword']        = 'login/forgotPassword';
$route['processForgotPassword'] = 'login/processForgotPassword';

// Forced password change
$route['changePassword']        = 'fms/changePassword';
$route['processChangePassword'] = 'fms/processChangePassword';

// Email notification tester (super admin)
$route['emailTester']    = 'fms/emailTester';
$route['sendTestEmail']  = 'fms/sendTestEmail';

$route['404_override'] = '';
$route['translate_uri_dashes'] = FALSE;