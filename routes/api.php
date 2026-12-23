<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\IndividualController;
use App\Http\Controllers\Api\TeamController;
use App\Http\Controllers\Api\ContractController;
use App\Http\Controllers\Api\MatchController;
use App\Http\Controllers\Api\MatchCallupController;

Route::post('/login', [AuthController::class, 'login']);

// "Has anything changed?" for the alerts: one number read from a file, no login check (nothing private in it)
Route::get('/alerts/version', [\App\Http\Controllers\Api\AlertsController::class, 'version']);
// The same for one task's conversation (an open chat asks every few seconds)
Route::get('/tasks/chat-version', [\App\Http\Controllers\Api\TaskController::class, 'chatVersion']);

Route::middleware('auth:sanctum')->group(function () {

    // Meetings of the people concerned, and the discussion points they propose (before the meeting starts)
    Route::get('/meetings/mine', [\App\Http\Controllers\Api\MeetingPointController::class, 'mine']);
    Route::get('/meetings/mine/notices', [\App\Http\Controllers\Api\MeetingPointController::class, 'myNotices']);
    Route::post('/meetings/points/delete', [\App\Http\Controllers\Api\MeetingPointController::class, 'destroy']);
    Route::post('/meetings/{id}/points', [\App\Http\Controllers\Api\MeetingPointController::class, 'store'])->whereNumber('id');

    // The alerts ask this every few seconds: they reload only when it changes
    // Everything the alerts are made from, in one request
    Route::get('/alerts/all', [\App\Http\Controllers\Api\AlertsController::class, 'all']);

    // Improvement Programs Routes
    Route::get('/improvement-programs', [\App\Http\Controllers\Api\ImprovementProgramController::class, 'index']);
    Route::post('/improvement-programs/create', [\App\Http\Controllers\Api\ImprovementProgramController::class, 'create']);
    Route::post('/improvement-programs/update', [\App\Http\Controllers\Api\ImprovementProgramController::class, 'update']);
    Route::post('/improvement-programs/delete', [\App\Http\Controllers\Api\ImprovementProgramController::class, 'delete']);

    // Training Sessions Routes
    Route::get('/training-sessions/mine', [App\Http\Controllers\Api\TrainingSessionController::class, 'mine']);
    Route::get('/training-sessions/mine/notices', [App\Http\Controllers\Api\TrainingSessionController::class, 'myNotices']);
    Route::get('/training-sessions', [App\Http\Controllers\Api\TrainingSessionController::class, 'index']);
    Route::post('/training-sessions/create', [App\Http\Controllers\Api\TrainingSessionController::class, 'store']);
    Route::post('/training-sessions/update', [App\Http\Controllers\Api\TrainingSessionController::class, 'update']);
    Route::post('/training-sessions/delete', [App\Http\Controllers\Api\TrainingSessionController::class, 'destroy']);
    Route::post('/training-sessions/update-status', [App\Http\Controllers\Api\TrainingSessionController::class, 'updateStatus']);

    // Training Attendance Routes
    Route::get('/training-sessions/{sessionId}/attendance', [App\Http\Controllers\Api\TrainingAttendanceController::class, 'getSessionAttendance']);
    Route::post('/training-attendance/save', [App\Http\Controllers\Api\TrainingAttendanceController::class, 'saveAttendance']);

    // Members' opinions: sent from the personal space, replied to (and a suggestion rated) by the management
    // Tasks: the member's own (and the conversation), the management's (tasks.*)
    Route::get('/tasks/mine', [App\Http\Controllers\Api\TaskController::class, 'mine']);
    Route::get('/tasks', [App\Http\Controllers\Api\TaskController::class, 'index']);
    Route::get('/tasks/templates', [App\Http\Controllers\Api\TaskController::class, 'templates']);
    Route::get('/tasks/upcoming', [App\Http\Controllers\Api\TaskController::class, 'upcoming']);
    Route::get('/tasks/users', [App\Http\Controllers\Api\TaskController::class, 'users']);
    Route::post('/tasks/create', [App\Http\Controllers\Api\TaskController::class, 'store']);
    Route::post('/tasks/update', [App\Http\Controllers\Api\TaskController::class, 'update']);
    Route::post('/tasks/status', [App\Http\Controllers\Api\TaskController::class, 'status']);
    Route::post('/tasks/templates/toggle', [App\Http\Controllers\Api\TaskController::class, 'toggle']);
    Route::post('/tasks/delete', [App\Http\Controllers\Api\TaskController::class, 'destroy']);
    Route::post('/tasks/delete-many', [App\Http\Controllers\Api\TaskController::class, 'destroyMany']);
    Route::post('/tasks/seen', [App\Http\Controllers\Api\TaskController::class, 'seen']);
    Route::get('/tasks/messages', [App\Http\Controllers\Api\TaskController::class, 'messages']);
    Route::post('/tasks/messages/update', [\App\Http\Controllers\Api\TaskController::class, 'editMessage']);
    Route::post('/tasks/messages/delete', [\App\Http\Controllers\Api\TaskController::class, 'deleteMessage']);
    Route::post('/tasks/messages/send', [App\Http\Controllers\Api\TaskController::class, 'send']);

    Route::get('/feedback/mine', [App\Http\Controllers\Api\MemberFeedbackController::class, 'mine']);
    Route::post('/feedback/mine/create', [App\Http\Controllers\Api\MemberFeedbackController::class, 'storeMine']);
    Route::post('/feedback/mine/delete', [App\Http\Controllers\Api\MemberFeedbackController::class, 'destroyMine']);
    Route::post('/feedback/mine/seen', [App\Http\Controllers\Api\MemberFeedbackController::class, 'seenMine']);
    Route::get('/feedback', [App\Http\Controllers\Api\MemberFeedbackController::class, 'index']);
    Route::post('/feedback/read', [App\Http\Controllers\Api\MemberFeedbackController::class, 'markRead']);
    Route::post('/feedback/reply', [App\Http\Controllers\Api\MemberFeedbackController::class, 'reply']);
    Route::post('/feedback/delete', [App\Http\Controllers\Api\MemberFeedbackController::class, 'destroy']);

    // Absences Routes (using app_absences table)
    Route::get('/absences/mine', [App\Http\Controllers\Api\AbsenceController::class, 'mine']);
    Route::post('/absences/mine/justify', [App\Http\Controllers\Api\AbsenceController::class, 'justifyMine']);
    Route::post('/absences/mine/request', [App\Http\Controllers\Api\AbsenceController::class, 'requestMine']);
    Route::get('/absences', [App\Http\Controllers\Api\AbsenceController::class, 'index']);
    Route::post('/absences/create', [App\Http\Controllers\Api\AbsenceController::class, 'store']);
    Route::post('/absences/update-justification', [App\Http\Controllers\Api\AbsenceController::class, 'updateJustification']);
    Route::post('/absences/justify', [App\Http\Controllers\Api\AbsenceController::class, 'justify']);
    Route::post('/absences/delete', [App\Http\Controllers\Api\AbsenceController::class, 'destroy']);

    Route::get('/user', [AuthController::class, 'user']);
    // The Android app's notifications: this phone's token (null when signing out)
    Route::post('/me/push-token', [App\Http\Controllers\Api\PushTokenController::class, 'store']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Roles Routes
    Route::get('/roles', [RoleController::class, 'index']);
    Route::post('/roles/create', [RoleController::class, 'store']);
    Route::post('/roles/show', [RoleController::class, 'show']);
    Route::post('/roles/update', [RoleController::class, 'update']);
    Route::post('/roles/delete', [RoleController::class, 'destroy']);
    // A member's own permissions, in place of their role's
    Route::post('/users/permissions', [\App\Http\Controllers\Api\UserController::class, 'permissions']);
    // The roles page's sections
    Route::get('/role-sections', [\App\Http\Controllers\Api\RoleSectionController::class, 'index']);
    Route::post('/role-sections/create', [\App\Http\Controllers\Api\RoleSectionController::class, 'store']);
    Route::post('/role-sections/update', [\App\Http\Controllers\Api\RoleSectionController::class, 'update']);
    Route::post('/role-sections/delete', [\App\Http\Controllers\Api\RoleSectionController::class, 'destroy']);
    Route::post('/role-sections/move', [\App\Http\Controllers\Api\RoleSectionController::class, 'move']);

    // Users Routes
    Route::get('/users', [UserController::class, 'index']);
    Route::post('/users/create', [UserController::class, 'store']);
    Route::post('/users/show', [UserController::class, 'show']);
    Route::post('/users/update', [UserController::class, 'update']);
    Route::post('/users/password', [UserController::class, 'password']);
    Route::post('/users/password/generate', [UserController::class, 'generatePassword']);
    Route::post('/users/delete', [UserController::class, 'destroy']);

    // Individuals Routes
    Route::get('/individuals', [IndividualController::class, 'index']);
    Route::post('/individuals/create', [IndividualController::class, 'store']);
    Route::post('/individuals/show', [IndividualController::class, 'show']);
    Route::post('/individuals/update', [IndividualController::class, 'update']);
    Route::post('/individuals/delete', [IndividualController::class, 'destroy']);
    Route::post('/individuals/print', [IndividualController::class, 'printInternalSystem']);

    // Teams Routes
    Route::get('/teams', [TeamController::class, 'index']);
    Route::post('/teams/create', [TeamController::class, 'store']);
    Route::post('/teams/show', [TeamController::class, 'show']);
    Route::post('/teams/update', [TeamController::class, 'update']);
    Route::post('/teams/delete', [TeamController::class, 'destroy']);

    // Contracts Routes
    Route::get('/contracts', [ContractController::class, 'index']);
    Route::post('/contracts/create', [ContractController::class, 'store']);
    Route::post('/contracts/show', [ContractController::class, 'show']);
    Route::post('/contracts/update', [ContractController::class, 'update']);
    Route::post('/contracts/delete', [ContractController::class, 'destroy']);

    // Funds Routes
    Route::get('/funds', [\App\Http\Controllers\Api\FundController::class, 'index']);
    Route::post('/funds/create', [\App\Http\Controllers\Api\FundController::class, 'store']);
    Route::post('/funds/update', [\App\Http\Controllers\Api\FundController::class, 'update']);
    Route::post('/funds/delete', [\App\Http\Controllers\Api\FundController::class, 'destroy']);

    // Fund Transactions Routes
    Route::get('/transactions', [\App\Http\Controllers\Api\FundTransactionController::class, 'index']);
    Route::post('/transactions/create', [\App\Http\Controllers\Api\FundTransactionController::class, 'store']);
    Route::post('/transactions/delete', [\App\Http\Controllers\Api\FundTransactionController::class, 'destroy']);

    // Payments Routes
    Route::get('/payments', [\App\Http\Controllers\Api\PaymentController::class, 'index']);
    Route::post('/payments/create', [\App\Http\Controllers\Api\PaymentController::class, 'store']);
    Route::post('/payments/update', [\App\Http\Controllers\Api\PaymentController::class, 'update']);
    Route::post('/payments/delete', [\App\Http\Controllers\Api\PaymentController::class, 'destroy']);
    Route::post('/payments/return', [\App\Http\Controllers\Api\PaymentController::class, 'returnPayment']);
    // Whether a payment or an expense can be transferred, changed on its own
    Route::post('/payments/transferable', [\App\Http\Controllers\Api\PaymentController::class, 'setTransferable']);
    // A transferable payment to a member, paid from another fund
    Route::post('/payments/transfer', [\App\Http\Controllers\Api\PaymentController::class, 'transfer']);
    // Every transferable payment of one fund, paid from another one
    Route::post('/payments/transfer-all', [\App\Http\Controllers\Api\PaymentController::class, 'transferAll']);

    // Purchases on credit (in the payments & expenses table) and their payments
    Route::get('/payments/credit', [\App\Http\Controllers\Api\CreditPurchaseController::class, 'index']);
    Route::post('/payments/credit/create', [\App\Http\Controllers\Api\CreditPurchaseController::class, 'store']);
    Route::post('/payments/credit/update', [\App\Http\Controllers\Api\CreditPurchaseController::class, 'update']);
    Route::post('/payments/credit/delete', [\App\Http\Controllers\Api\CreditPurchaseController::class, 'destroy']);
    Route::post('/payments/credit/pay', [\App\Http\Controllers\Api\CreditPurchaseController::class, 'pay']);
    Route::post('/payments/credit/payments/delete', [\App\Http\Controllers\Api\CreditPurchaseController::class, 'destroyPayment']);

    // Equipments Routes
    Route::get('/equipments', [\App\Http\Controllers\Api\EquipmentController::class, 'index']);
    Route::post('/equipments/create', [\App\Http\Controllers\Api\EquipmentController::class, 'store']);
    Route::post('/equipments/update', [\App\Http\Controllers\Api\EquipmentController::class, 'update']);
    Route::post('/equipments/delete', [\App\Http\Controllers\Api\EquipmentController::class, 'destroy']);

    // Equipment Operations Routes
    Route::get('/equipment-operations', [\App\Http\Controllers\Api\EquipmentOperationController::class, 'index']);
    Route::post('/equipment-operations/create', [\App\Http\Controllers\Api\EquipmentOperationController::class, 'store']);
    Route::post('/equipment-operations/return', [\App\Http\Controllers\Api\EquipmentOperationController::class, 'returnEquipment']);
    Route::post('/equipment-operations/undo-return', [\App\Http\Controllers\Api\EquipmentOperationController::class, 'undoReturnEquipment']);
    Route::post('/equipment-operations/update', [\App\Http\Controllers\Api\EquipmentOperationController::class, 'update']);
    Route::post('/equipment-operations/delete', [\App\Http\Controllers\Api\EquipmentOperationController::class, 'destroy']);

    // Disciplinary Routes
    Route::get('/disciplinary', [\App\Http\Controllers\Api\DisciplinaryController::class, 'index']);
    // Personal space: the signed-in user's own disciplinary actions
    Route::get('/disciplinary/mine', [\App\Http\Controllers\Api\DisciplinaryController::class, 'mine']);
    // The hearings the signed-in user runs (their officer)
    Route::get('/disciplinary/officiating', [\App\Http\Controllers\Api\DisciplinaryController::class, 'officiating']);
    Route::post('/disciplinary/mine/reply', [\App\Http\Controllers\Api\DisciplinaryController::class, 'reply']);
    Route::post('/disciplinary/create', [\App\Http\Controllers\Api\DisciplinaryController::class, 'store']);
    Route::post('/disciplinary/update', [\App\Http\Controllers\Api\DisciplinaryController::class, 'update']);
    Route::post('/disciplinary/delete', [\App\Http\Controllers\Api\DisciplinaryController::class, 'destroy']);
    Route::post('/disciplinary/{id}/upload-document', [\App\Http\Controllers\Api\DisciplinaryController::class, 'uploadDocument']);

    // Correspondences Routes
    Route::get('/correspondences', [\App\Http\Controllers\Api\CorrespondenceController::class, 'index']);
    Route::post('/correspondences/create', [\App\Http\Controllers\Api\CorrespondenceController::class, 'store']);
    Route::post('/correspondences/update', [\App\Http\Controllers\Api\CorrespondenceController::class, 'update']);
    Route::post('/correspondences/delete', [\App\Http\Controllers\Api\CorrespondenceController::class, 'destroy']);

    // Player Evaluations Routes
    Route::get('/player-evaluations', [\App\Http\Controllers\Api\PlayerEvaluationController::class, 'index']);
    Route::post('/player-evaluations/create', [\App\Http\Controllers\Api\PlayerEvaluationController::class, 'store']);
    // A group evaluation, from the Excel sheet of the active players
    Route::post('/player-evaluations/bulk', [\App\Http\Controllers\Api\PlayerEvaluationController::class, 'bulk']);
    Route::post('/player-evaluations/update', [\App\Http\Controllers\Api\PlayerEvaluationController::class, 'update']);
    Route::post('/player-evaluations/delete', [\App\Http\Controllers\Api\PlayerEvaluationController::class, 'destroy']);

    // Contract Reviews Routes
    Route::get('/contract-reviews', [\App\Http\Controllers\Api\ContractReviewController::class, 'index']);
    Route::post('/contract-reviews/create', [\App\Http\Controllers\Api\ContractReviewController::class, 'create']);
    Route::post('/contract-reviews/update', [\App\Http\Controllers\Api\ContractReviewController::class, 'update']);
    Route::post('/contract-reviews/delete', [\App\Http\Controllers\Api\ContractReviewController::class, 'delete']);

    // Match Attendance Routes
    Route::get('/matches/{id}/attendance', [\App\Http\Controllers\Api\MatchAttendanceController::class, 'getMatchAttendance']);
    Route::post('/match-attendance/save', [\App\Http\Controllers\Api\MatchAttendanceController::class, 'saveAttendance']);

    // Matches Routes
    Route::get('/matches/mine', [MatchController::class, 'mine']);
    Route::get('/matches/mine/notices', [MatchController::class, 'myNotices']);
    Route::get('/matches', [MatchController::class, 'index']);
    Route::post('/matches/create', [MatchController::class, 'store']);
    Route::post('/matches/update', [MatchController::class, 'update']);
    Route::post('/matches/delete', [MatchController::class, 'destroy']);
    Route::get('/matches/{id}/events', [MatchController::class, 'getMatchEvents']);

    // Match Callups Routes
    Route::get('/matches/callups/{match_id}', [MatchCallupController::class, 'index']);
    Route::post('/matches/callups/create', [MatchCallupController::class, 'store']);
    Route::post('/matches/callups/delete', [MatchCallupController::class, 'destroy']);
    Route::post('/matches/callups/lineup', [MatchCallupController::class, 'saveLineup']);
    Route::post('/matches/callups/stats', [MatchCallupController::class, 'saveStats']);

    // Administrative Match Reports Routes
    Route::get('/administrative-reports/{match_id}', [\App\Http\Controllers\Api\AdministrativeMatchReportController::class, 'show']);
    // The report: a picture of the paper report
    Route::post('/administrative-reports/image', [\App\Http\Controllers\Api\AdministrativeMatchReportController::class, 'saveImage']);

    // Medical Records Routes
    Route::get('/medical-records/mine/notices', [\App\Http\Controllers\Api\PlayerMedicalRecordController::class, 'myNotices']);
    Route::get('/medical-records/mine', [\App\Http\Controllers\Api\PlayerMedicalRecordController::class, 'mine']);
    Route::get('/medical-records', [\App\Http\Controllers\Api\PlayerMedicalRecordController::class, 'index']);
    Route::post('/medical-records/create', [\App\Http\Controllers\Api\PlayerMedicalRecordController::class, 'store']);
    Route::post('/medical-records/update/{id}', [\App\Http\Controllers\Api\PlayerMedicalRecordController::class, 'update']);
    Route::post('/medical-records/delete/{id}', [\App\Http\Controllers\Api\PlayerMedicalRecordController::class, 'destroy']);

    // Player Clearance Routes
    Route::get('/player-clearance/{player_id}', [\App\Http\Controllers\Api\PlayerClearanceController::class, 'show']);
    Route::post('/player-clearance', [\App\Http\Controllers\Api\PlayerClearanceController::class, 'updateOrCreate']);
    Route::delete('/player-clearance/{player_id}', [\App\Http\Controllers\Api\PlayerClearanceController::class, 'destroy']);
    // Clearance in three steps: every member's card, a department's signature (and its withdrawal), closing the file
    Route::get('/player-clearances', [\App\Http\Controllers\Api\PlayerClearanceController::class, 'index']);
    Route::post('/player-clearance/{player_id}/sign', [\App\Http\Controllers\Api\PlayerClearanceController::class, 'sign']);
    Route::post('/player-clearance/{player_id}/unsign', [\App\Http\Controllers\Api\PlayerClearanceController::class, 'unsign']);
    Route::post('/player-clearance/{player_id}/close', [\App\Http\Controllers\Api\PlayerClearanceController::class, 'close']);

    // Travels (travel_itineraries)
    Route::get('/travels/mine', [\App\Http\Controllers\Api\TravelItineraryController::class, 'mine']);
    Route::get('/travels/mine/notices', [\App\Http\Controllers\Api\TravelItineraryController::class, 'myNotices']);
    Route::get('/travels', [\App\Http\Controllers\Api\TravelItineraryController::class, 'index']);
    Route::get('/travels/options', [\App\Http\Controllers\Api\TravelItineraryController::class, 'options']);
    Route::post('/travels/create', [\App\Http\Controllers\Api\TravelItineraryController::class, 'store']);
    Route::post('/travels/update', [\App\Http\Controllers\Api\TravelItineraryController::class, 'update']);
    Route::post('/travels/delete', [\App\Http\Controllers\Api\TravelItineraryController::class, 'destroy']);

    // Debts: loans put into a fund, with their repayments
    Route::get('/debts', [\App\Http\Controllers\Api\DebtController::class, 'index']);
    Route::post('/debts/create', [\App\Http\Controllers\Api\DebtController::class, 'store']);
    Route::post('/debts/update', [\App\Http\Controllers\Api\DebtController::class, 'update']);
    Route::post('/debts/delete', [\App\Http\Controllers\Api\DebtController::class, 'destroy']);
    Route::post('/debts/repay', [\App\Http\Controllers\Api\DebtController::class, 'repay']);
    Route::post('/debts/repayments/delete', [\App\Http\Controllers\Api\DebtController::class, 'destroyRepayment']);

    // General goals: a goal, the member responsible for it and its season
    Route::get('/goals', [\App\Http\Controllers\Api\GeneralGoalController::class, 'index']);
    Route::get('/goals/options', [\App\Http\Controllers\Api\GeneralGoalController::class, 'options']);
    Route::post('/goals/create', [\App\Http\Controllers\Api\GeneralGoalController::class, 'store']);
    Route::post('/goals/update', [\App\Http\Controllers\Api\GeneralGoalController::class, 'update']);
    Route::post('/goals/delete', [\App\Http\Controllers\Api\GeneralGoalController::class, 'destroy']);

    // The loyalty and encouragement register (سجلّ الوفاء والتحفيز)
    Route::get('/honors', [\App\Http\Controllers\Api\HonorController::class, 'index']);
    Route::get('/honors/options', [\App\Http\Controllers\Api\HonorController::class, 'options']);
    Route::post('/honors/create', [\App\Http\Controllers\Api\HonorController::class, 'store']);
    Route::post('/honors/update', [\App\Http\Controllers\Api\HonorController::class, 'update']);
    Route::post('/honors/delete', [\App\Http\Controllers\Api\HonorController::class, 'destroy']);
    Route::post('/honors/delete-many', [\App\Http\Controllers\Api\HonorController::class, 'destroyMany']);

});

use App\Http\Controllers\Api\MeetingController;
use App\Http\Controllers\Api\DecisionController;
Route::apiResource('meetings', MeetingController::class);
Route::apiResource('decisions', DecisionController::class);

use App\Http\Controllers\ClubController;
Route::get('/clubs', [ClubController::class, 'index']);
Route::post('/clubs/create', [ClubController::class, 'store']);
Route::post('/clubs/update/{id}', [ClubController::class, 'update']);
Route::delete('/clubs/delete/{id}', [ClubController::class, 'destroy']);


Route::get('/debug-logs', function() { return implode('', array_slice(file(storage_path('logs/laravel.log')), -100)); });

