<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Seeded into every tenant from this list (spec R1), so adding, renaming or removing a
 * case changes what tenants hold on the next migration run.
 */
enum Permission: string
{
    case BriefsCreate = 'briefs.create';
    case BriefsProcess = 'briefs.process';
    case ProjectsView = 'projects.view';
    case TasksView = 'tasks.view';
    case WorkEdit = 'work.edit';
    case TasksWorkOwn = 'tasks.work-own';
    case WorkArchive = 'work.archive';
    case MilestonesPrioritise = 'milestones.prioritise';
    case CalendarsViewOthers = 'calendars.view-others';
    case BookingsManageOwn = 'bookings.manage-own';
    case BookingsManageOthers = 'bookings.manage-others';
    case SchedulePin = 'schedule.pin';
    case TimeRegister = 'time.register';
    case TimeViewOthers = 'time.view-others';
    case ReportsViewOwn = 'reports.view-own';
    case ReportsView = 'reports.view';
    case AiGhostwriter = 'ai.ghostwriter';
    case ProofsSend = 'proofs.send';
    case AlertsView = 'alerts.view';
    case PeopleManage = 'people.manage';
    case PeopleImpersonate = 'people.impersonate';
    case TenantSettingsManage = 'tenant-settings.manage';
    case BrandsSeeAll = 'brands.see-all';
    case AuditView = 'audit.view';
}
