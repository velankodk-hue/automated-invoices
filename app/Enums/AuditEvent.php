<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Security-relevant events written to the activity log.
 */
enum AuditEvent: string
{
    case LoggedIn = 'logged_in';
    case UserInvited = 'user_invited';
    case InvitationResent = 'invitation_resent';
    case InvitationAccepted = 'invitation_accepted';
    case RoleChanged = 'role_changed';
    case RolePermissionsChanged = 'role_permissions_changed';
    case RoleCreated = 'role_created';
    case RoleDeleted = 'role_deleted';
    case UserDeactivated = 'user_deactivated';
    case UserReactivated = 'user_reactivated';
    case TwoFactorEnabled = 'two_factor_enabled';
    case TwoFactorDisabled = 'two_factor_disabled';
    case TwoFactorReset = 'two_factor_reset';
    case RecoveryCodesRegenerated = 'recovery_codes_regenerated';
    case SecuritySettingsChanged = 'security_settings_changed';
    case SuperAdminCreated = 'super_admin_created';
    case EconomicConnected = 'economic_connected';
    case EconomicTokenReplaced = 'economic_token_replaced';
    case EconomicDisconnected = 'economic_disconnected';
    case EconomicConnectionTested = 'economic_connection_tested';
    case InvoicingSettingsChanged = 'invoicing_settings_changed';
    case SourceSettingsChanged = 'source_settings_changed';
    case SourceCutOverMovedEarlier = 'source_cut_over_moved_earlier';
    case SourceDeactivated = 'source_deactivated';
    case SourceActivated = 'source_activated';
    case IngestTokenCreated = 'ingest_token_created';
    case IngestTokenRevoked = 'ingest_token_revoked';
    case AddressCountrySet = 'address_country_set';
    case PlaceAliasChanged = 'place_alias_changed';
    case CityCountryChanged = 'city_country_changed';

    public function label(): string
    {
        return match ($this) {
            self::LoggedIn => __('Logged in'),
            self::UserInvited => __('Invited'),
            self::InvitationResent => __('Invitation resent'),
            self::InvitationAccepted => __('Accepted the invitation'),
            self::RoleChanged => __('Role changed'),
            self::RolePermissionsChanged => __('Role permissions changed'),
            self::RoleCreated => __('Role created'),
            self::RoleDeleted => __('Role deleted'),
            self::UserDeactivated => __('Deactivated'),
            self::UserReactivated => __('Reactivated'),
            self::TwoFactorEnabled => __('Two-factor enabled'),
            self::TwoFactorDisabled => __('Two-factor disabled'),
            self::TwoFactorReset => __('Two-factor reset'),
            self::RecoveryCodesRegenerated => __('Recovery codes regenerated'),
            self::SecuritySettingsChanged => __('Security settings changed'),
            self::SuperAdminCreated => __('Made super admin'),
            self::EconomicConnected => __('e-conomic connected'),
            self::EconomicTokenReplaced => __('e-conomic grant token replaced'),
            self::EconomicDisconnected => __('e-conomic disconnected'),
            self::EconomicConnectionTested => __('e-conomic connection tested'),
            self::InvoicingSettingsChanged => __('Invoicing defaults changed'),
            self::SourceSettingsChanged => __('Source settings changed'),
            self::SourceCutOverMovedEarlier => __('Cut-over date moved earlier'),
            self::SourceDeactivated => __('Source deactivated'),
            self::SourceActivated => __('Source activated'),
            self::IngestTokenCreated => __('MCP token created'),
            self::IngestTokenRevoked => __('MCP token revoked'),
            self::AddressCountrySet => __('Address country set'),
            self::PlaceAliasChanged => __('Place alias changed'),
            self::CityCountryChanged => __('City country changed'),
        };
    }
}
