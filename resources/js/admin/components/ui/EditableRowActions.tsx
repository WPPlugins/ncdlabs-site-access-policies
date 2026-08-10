import { IconActionButton } from './IconActionButton';
import { Icons } from './icons';
import { __ } from '../../lib/i18n';

type Props = {
  editing: boolean;
  busy?: boolean;
  saveDisabled?: boolean;
  onEdit: () => void;
  onCancel: () => void;
  onSave: () => void;
  onRevoke: () => void;
  revokeLabel?: string;
  editLabel?: string;
  saveLabel?: string;
  cancelLabel?: string;
};

/** Revoke+Edit, or Cancel+Save while editing. */
export function EditableRowActions({
  editing,
  busy = false,
  saveDisabled = false,
  onEdit,
  onCancel,
  onSave,
  onRevoke,
  revokeLabel = __('Revoke', 'ncdlabs-site-access-policies'),
  editLabel = __('Edit', 'ncdlabs-site-access-policies'),
  saveLabel = __('Save', 'ncdlabs-site-access-policies'),
  cancelLabel = __('Cancel', 'ncdlabs-site-access-policies'),
}: Props) {
  return (
    <div className="wpapm-actions wpapm-actions--end">
      {editing ? (
        <>
          <IconActionButton label={cancelLabel} variant="secondary" disabled={busy} onClick={onCancel}>
            <Icons.close />
          </IconActionButton>
          <IconActionButton
            label={saveLabel}
            variant="primary"
            loading={busy}
            disabled={saveDisabled}
            onClick={onSave}
          >
            <Icons.check />
          </IconActionButton>
        </>
      ) : (
        <>
          <IconActionButton label={revokeLabel} variant="danger" disabled={busy} onClick={onRevoke}>
            <Icons.trash />
          </IconActionButton>
          <IconActionButton label={editLabel} variant="secondary" disabled={busy} onClick={onEdit}>
            <Icons.edit />
          </IconActionButton>
        </>
      )}
    </div>
  );
}
