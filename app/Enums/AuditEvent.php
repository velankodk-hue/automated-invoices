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
    case LocationCountrySet = 'location_country_set';
    case MerchantChargeDecided = 'merchant_charge_decided';
    case ClientFlagsChanged = 'client_flags_changed';
    case AdhocRecipientSet = 'adhoc_recipient_set';
    case ItemExcluded = 'item_excluded';
    case ItemUnexcluded = 'item_unexcluded';
    case BlockerOverridden = 'blocker_overridden';
    case CustomerLinked = 'customer_linked';
    case CustomerUnlinked = 'customer_unlinked';
    case CustomerCreated = 'customer_created';
    case DuplicateCheckRequested = 'duplicate_check_requested';
    case AgreementSwitched = 'agreement_switched';
    case AgreementInvalidated = 'agreement_invalidated';
    case DraftsRequested = 'drafts_requested';
    case InvoiceRetried = 'invoice_retried';
    case DraftChangeReviewed = 'draft_change_reviewed';
    case DraftUpdated = 'draft_updated';
    case ChangeReverted = 'change_reverted';
    case RetentionSettingsChanged = 'retention_settings_changed';
    case PersonalDataRedacted = 'personal_data_redacted';
    case AlertPreferencesChanged = 'alert_preferences_changed';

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
            self::LocationCountrySet => __('Country set for one hire'),
            self::MerchantChargeDecided => __('Payment link answered'),
            self::ClientFlagsChanged => __('Client flags changed'),
            self::AdhocRecipientSet => __('Ad hoc recipient set'),
            self::ItemExcluded => __('Hire excluded'),
            self::ItemUnexcluded => __('Hire included again'),
            self::BlockerOverridden => __('Blocker overridden'),
            self::CustomerLinked => __('Client linked to a customer'),
            self::CustomerUnlinked => __('Client unlinked'),
            self::CustomerCreated => __('e-conomic customer created'),
            self::DuplicateCheckRequested => __('Duplicate check requested'),
            self::AgreementSwitched => __('e-conomic agreement switched'),
            self::AgreementInvalidated => __('e-conomic refused the token'),
            self::DraftsRequested => __('Drafts requested'),
            self::InvoiceRetried => __('Draft retried'),
            self::DraftChangeReviewed => __('Change after draft reviewed'),
            self::DraftUpdated => __('Draft updated in e-conomic'),
            self::ChangeReverted => __('Change reverted in CDS, data matches the draft again'),
            self::RetentionSettingsChanged => __('Data retention settings changed'),
            self::PersonalDataRedacted => __('Personal data redacted'),
            self::AlertPreferencesChanged => __('Notification settings changed'),
        };
    }
}
