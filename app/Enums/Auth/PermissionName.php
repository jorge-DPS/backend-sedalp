<?php

namespace App\Enums\Auth;

enum PermissionName: string
{
    case MUNICIPAL_POAS_VIEW = 'municipal.poas.view';
    case MUNICIPAL_POAS_CREATE = 'municipal.poas.create';
    case MUNICIPAL_POAS_UPDATE = 'municipal.poas.update';
    case MUNICIPAL_DOCUMENTS_VIEW = 'municipal.documents.view';
    case MUNICIPAL_DOCUMENTS_UPLOAD = 'municipal.documents.upload';
    case MUNICIPAL_DOCUMENTS_PUBLISH = 'municipal.documents.publish';
    case MUNICIPAL_AUTHORITIES_VIEW = 'municipal.authorities.view';
    case MUNICIPAL_AUTHORITIES_CREATE = 'municipal.authorities.create';
    case MUNICIPAL_AUTHORITIES_UPDATE = 'municipal.authorities.update';
    case MUNICIPAL_AUTHORITIES_PUBLISH = 'municipal.authorities.publish';
    case MUNICIPAL_AUTHORITY_PHOTOS_UPDATE = 'municipal.authorities.photos.update';

    case INVESTMENT_CATALOGS_VIEW = 'investment.catalogs.view';
    case INVESTMENT_CATALOGS_CREATE = 'investment.catalogs.create';
    case INVESTMENT_CATALOGS_UPDATE = 'investment.catalogs.update';
    case INVESTMENT_PROJECTS_VIEW = 'investment.projects.view';
    case INVESTMENT_PROJECTS_CREATE = 'investment.projects.create';
    case INVESTMENT_PROJECTS_UPDATE = 'investment.projects.update';
    case INVESTMENT_PROJECTS_DELETE = 'investment.projects.delete';
    case INVESTMENT_PROJECTS_PUBLISH = 'investment.projects.publish';
    case INVESTMENT_SOURCES_VIEW = 'investment.sources.view';
    case INVESTMENT_SOURCES_CREATE = 'investment.sources.create';
    case INVESTMENT_SOURCES_UPDATE = 'investment.sources.update';
    case INVESTMENT_BUDGETS_VIEW = 'investment.budgets.view';
    case INVESTMENT_BUDGETS_CREATE = 'investment.budgets.create';
    case INVESTMENT_BUDGETS_REVISE = 'investment.budgets.revise';

    case CONTENT_VIEW = 'content.view';
    case CONTENT_UPDATE = 'content.update';
    case CONTENT_MEDIA_CREATE = 'content.media.create';
    case CONTENT_MEDIA_DELETE = 'content.media.delete';
    // Personal
    case STAFF_VIEW = 'staff.view';
    case STAFF_CREATE = 'staff.create';
    case STAFF_UPDATE = 'staff.update';
    case STAFF_STATUS_UPDATE = 'staff.status.update';
    case STAFF_DELETE = 'staff.delete';

    // Cargos
    case POSITIONS_VIEW = 'positions.view';
    case POSITIONS_CREATE = 'positions.create';
    case POSITIONS_UPDATE = 'positions.update';
    case POSITIONS_DELETE = 'positions.delete';

    // Profesiones
    case PROFESSIONS_VIEW = 'professions.view';
    case PROFESSIONS_CREATE = 'professions.create';
    case PROFESSIONS_UPDATE = 'professions.update';
    case PROFESSIONS_DELETE = 'professions.delete';

    // Usuarios
    case USERS_VIEW = 'users.view';
    case USERS_CREATE = 'users.create';
    case USERS_UPDATE = 'users.update';
    case USERS_STATUS_UPDATE = 'users.status.update';
    case USERS_DELETE = 'users.delete';
    case USERS_TRASH_VIEW = 'users.trash.view';
    case USERS_RESTORE = 'users.restore';

    // Roles
    case ROLES_VIEW = 'roles.view';
    case ROLES_CREATE = 'roles.create';
    case ROLES_UPDATE = 'roles.update';
    case ROLES_DELETE = 'roles.delete';
    case ROLES_ASSIGN = 'roles.assign';

    // Permisos
    case PERMISSIONS_VIEW = 'permissions.view';

    case MAPS_VIEW = 'maps.view';
    case MAPS_CREATE = 'maps.create';
    case MAPS_UPDATE = 'maps.update';
    case MAPS_PUBLISH = 'maps.publish';
    // Regiones
    case REGIONS_VIEW = 'regions.view';
    case REGIONS_CREATE = 'regions.create';
    case REGIONS_UPDATE = 'regions.update';
    case REGIONS_DELETE = 'regions.delete';

    // Provincias
    case PROVINCES_VIEW = 'provinces.view';
    case PROVINCES_CREATE = 'provinces.create';
    case PROVINCES_UPDATE = 'provinces.update';
    case PROVINCES_DELETE = 'provinces.delete';

    // Municipios
    case MUNICIPALITIES_VIEW = 'municipalities.view';
    case MUNICIPALITIES_CREATE = 'municipalities.create';
    case MUNICIPALITIES_UPDATE = 'municipalities.update';
    case MUNICIPALITIES_DELETE = 'municipalities.delete';

    // Población
    case POPULATION_VIEW = 'population.view';
    case POPULATION_CREATE = 'population.create';
    case POPULATION_UPDATE = 'population.update';
    case POPULATION_DELETE = 'population.delete';

    // Asignaciones regionales
    case REGION_ASSIGNMENTS_VIEW = 'region_assignments.view';
    case REGION_ASSIGNMENTS_CREATE = 'region_assignments.create';
    case REGION_ASSIGNMENTS_UPDATE = 'region_assignments.update';

    // Asistencias técnicas
    case TECHNICAL_ASSISTANCES_VIEW = 'technical_assistances.view';
    case TECHNICAL_ASSISTANCES_CREATE = 'technical_assistances.create';
    case TECHNICAL_ASSISTANCES_UPDATE = 'technical_assistances.update';
    case TECHNICAL_ASSISTANCES_DELETE = 'technical_assistances.delete';

    // Unidades organizacionales
    case ORGANIZATIONAL_UNITS_VIEW = 'organizational_units.view';
    case ORGANIZATIONAL_UNITS_CREATE = 'organizational_units.create';
    case ORGANIZATIONAL_UNITS_UPDATE = 'organizational_units.update';
    case ORGANIZATIONAL_UNITS_DELETE = 'organizational_units.delete';

    // Noticias
    case NEWS_VIEW = 'news.view';
    case NEWS_CREATE = 'news.create';
    case NEWS_UPDATE = 'news.update';
    case NEWS_DELETE = 'news.delete';
    case NEWS_PUBLISH = 'news.publish';

    // Papelera de noticias
    case NEWS_TRASH_VIEW = 'news.trash.view';
    case NEWS_RESTORE = 'news.restore';
    case NEWS_FORCE_DELETE = 'news.force_delete';
}
