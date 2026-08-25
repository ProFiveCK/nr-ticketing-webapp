<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AgentController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\PortalTicketController;
use App\Http\Controllers\TicketAttachmentController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PortalTicketController::class, 'home'])->name('portal.home');
Route::get('/tickets/new', [PortalTicketController::class, 'create'])->name('portal.ticket.create');
Route::post('/tickets', [PortalTicketController::class, 'store'])->name('portal.ticket.store');
Route::get('/tickets/{ticket:uuid}', [PortalTicketController::class, 'show'])->name('portal.ticket.show');
Route::post('/tickets/{ticket:uuid}/reply', [PortalTicketController::class, 'reply'])->name('portal.ticket.reply');
Route::get('/tickets/{ticket:uuid}/messages/{message}/attachments/{index}', [TicketAttachmentController::class, 'show'])->whereNumber('index')->name('tickets.attachments.show');

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.store');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

Route::middleware('auth')->group(function (): void {
    Route::get('/agent', [AgentController::class, 'dashboard'])->name('agent.dashboard');
    Route::get('/agent/tickets', [AgentController::class, 'index'])->name('agent.tickets.index');
    Route::get('/agent/tickets/{ticket}', [AgentController::class, 'show'])->name('agent.tickets.show');
    Route::patch('/agent/tickets/{ticket}', [AgentController::class, 'update'])->name('agent.tickets.update');
    Route::post('/agent/tickets/{ticket}/messages', [AgentController::class, 'message'])->name('agent.tickets.message');

    Route::get('/admin/settings', [AdminController::class, 'settings'])->name('admin.settings');
    Route::post('/admin/settings', [AdminController::class, 'saveSettings'])->name('admin.settings.save');
    Route::post('/admin/settings/test-email', [AdminController::class, 'testEmailSettings'])->name('admin.settings.test-email');
    Route::post('/admin/departments', [AdminController::class, 'storeDepartment'])->name('admin.departments.store');
    Route::patch('/admin/departments/{department}', [AdminController::class, 'updateDepartment'])->name('admin.departments.update');
    Route::delete('/admin/departments/{department}', [AdminController::class, 'destroyDepartment'])->name('admin.departments.destroy');
    Route::post('/admin/help-topics', [AdminController::class, 'storeHelpTopic'])->name('admin.help-topics.store');
    Route::patch('/admin/help-topics/{helpTopic}', [AdminController::class, 'updateHelpTopic'])->name('admin.help-topics.update');
    Route::delete('/admin/help-topics/{helpTopic}', [AdminController::class, 'destroyHelpTopic'])->name('admin.help-topics.destroy');
    Route::post('/admin/email-channels', [AdminController::class, 'storeEmailChannel'])->name('admin.email-channels.store');
    Route::post('/admin/email-channels/poll', [AdminController::class, 'pollEmailChannels'])->name('admin.email-channels.poll');
    Route::patch('/admin/email-channels/{emailChannel}', [AdminController::class, 'updateEmailChannel'])->name('admin.email-channels.update');
    Route::delete('/admin/email-channels/{emailChannel}', [AdminController::class, 'destroyEmailChannel'])->name('admin.email-channels.destroy');
    Route::post('/admin/email-channels/{emailChannel}/test', [AdminController::class, 'testEmailChannel'])->name('admin.email-channels.test');
    Route::post('/admin/email-channels/{emailChannel}/poll', [AdminController::class, 'pollEmailChannels'])->name('admin.email-channels.poll-one');
    Route::post('/admin/agents', [AdminController::class, 'storeAgent'])->name('admin.agents.store');
    Route::patch('/admin/agents/{user}', [AdminController::class, 'updateAgent'])->name('admin.agents.update');
    Route::delete('/admin/agents/{user}', [AdminController::class, 'destroyAgent'])->name('admin.agents.destroy');
    Route::post('/admin/department-access', [AdminController::class, 'storeMembership'])->name('admin.department-access.store');
    Route::patch('/admin/department-access/{membership}', [AdminController::class, 'updateMembership'])->name('admin.department-access.update');
    Route::delete('/admin/department-access/{membership}', [AdminController::class, 'destroyMembership'])->name('admin.department-access.destroy');
});
