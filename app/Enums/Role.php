<?php

declare(strict_types=1);

namespace App\Enums;

enum Role: string
{
    case Briefer = 'briefer';
    case Creator = 'creator';
    case Planner = 'planner';
    case TenantAdmin = 'tenant_admin';

    /** Spec P4. */
    public function allowsFreelancer(): bool
    {
        return $this === self::Creator;
    }

    /** @return list<Permission> */
    public function permissions(): array
    {
        return match ($this) {
            self::Briefer => [
                Permission::BriefsCreate,
                Permission::ProjectsView,
                Permission::BookingsManageOwn,
            ],
            self::Creator => [
                Permission::ProjectsView,
                Permission::TasksView,
                Permission::TasksWorkOwn,
                Permission::BookingsManageOwn,
                Permission::TimeRegister,
                Permission::ReportsViewOwn,
                Permission::AiGhostwriter,
                Permission::ProofsSend,
            ],
            self::Planner => [
                ...self::Creator->permissions(),
                Permission::BriefsCreate,
                Permission::BriefsProcess,
                Permission::WorkEdit,
                Permission::WorkArchive,
                Permission::MilestonesPrioritise,
                Permission::CalendarsViewOthers,
                Permission::BookingsManageOthers,
                Permission::SchedulePin,
                Permission::TimeViewOthers,
                Permission::ReportsView,
                Permission::AlertsView,
            ],
            self::TenantAdmin => [
                ...self::Planner->permissions(),
                Permission::PeopleManage,
                Permission::PeopleImpersonate,
                Permission::TenantSettingsManage,
                Permission::BrandsSeeAll,
                Permission::AuditView,
            ],
        };
    }
}
