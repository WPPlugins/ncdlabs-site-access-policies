import type { AuthzNode, AuthzPredType } from '../lib/authzTree';
import { pred, summarizeAuthz } from '../lib/authzTree';
import { companionRequirementLabel, featureTier, hasFeature } from '../lib/features';
import { EditionBadge, LockedEditionPills } from './ui/EditionBadge';
import { Button } from './ui/Button';
import { UserMultiSelect } from './ui/UserMultiSelect';
import { RoleMultiSelect } from './ui/RoleMultiSelect';
import { AccessGroupMultiSelect } from './ui/AccessGroupMultiSelect';
import { __ } from '../lib/i18n';

type Props = {
  value: AuthzNode;
  onChange: (node: AuthzNode) => void;
  advanced: boolean;
};

type LeafOption = {
  type: AuthzPredType;
  label: string;
  feature?: string;
};

const LEAF_OPTIONS: LeafOption[] = [
  { type: 'allow_all', label: __('Anyone who completes authentication', 'ncdlabs-site-access-policies') },
  { type: 'any_logged_in', label: __('Any logged-in user', 'ncdlabs-site-access-policies') },
  { type: 'user_ids', label: __('Selected users', 'ncdlabs-site-access-policies') },
  { type: 'roles', label: __('Roles', 'ncdlabs-site-access-policies') },
  { type: 'capabilities', label: __('Capabilities', 'ncdlabs-site-access-policies') },
  { type: 'password_holder', label: __('Password holder', 'ncdlabs-site-access-policies') },
  { type: 'passkey_holder', label: __('Passkey holder', 'ncdlabs-site-access-policies'), feature: 'passkeys' },
  { type: 'authorized_user_record', label: __('Authorized user record', 'ncdlabs-site-access-policies') },
  { type: 'email_domain', label: __('Email domain', 'ncdlabs-site-access-policies'), feature: 'email_domains' },
  { type: 'access_group_ids', label: __('Access groups', 'ncdlabs-site-access-policies'), feature: 'access_groups' },
];

function leafAvailable(option: LeafOption): boolean {
  return !option.feature || hasFeature(option.feature);
}

function parseIds(values: unknown): number[] {
  if (!Array.isArray(values)) return [];
  return [...new Set(values.map((v) => Number(v)).filter((n) => Number.isInteger(n) && n > 0))];
}

function parseStrings(values: unknown): string[] {
  if (!Array.isArray(values)) return [];
  return [...new Set(values.map((v) => String(v).trim()).filter(Boolean))];
}

function updateAt(node: AuthzNode, path: number[], next: AuthzNode): AuthzNode {
  if (path.length === 0) return next;
  if (node.op === 'pred') return next;
  const [head, ...rest] = path;
  const children = [...node.children] as AuthzNode[];
  children[head] = updateAt(children[head], rest, next);
  if (node.op === 'not') return { op: 'not', children: [children[0]] };
  return { op: node.op, children };
}

function removeAt(node: AuthzNode, path: number[]): AuthzNode {
  if (path.length === 0) return pred('allow_all');
  if (node.op === 'pred') return node;
  const [head, ...rest] = path;
  if (rest.length === 0) {
    if (node.op === 'not') return pred('allow_all');
    const children = node.children.filter((_, i) => i !== head);
    if (children.length === 0) return pred('allow_all');
    if (children.length === 1) return children[0];
    return { op: node.op, children };
  }
  const children = [...node.children] as AuthzNode[];
  children[head] = removeAt(children[head], rest);
  if (node.op === 'not') return { op: 'not', children: [children[0]] };
  return { op: node.op, children };
}

function PredEditor({
  node,
  path,
  onChange,
}: {
  node: Extract<AuthzNode, { op: 'pred' }>;
  path: number[];
  onChange: (path: number[], next: AuthzNode) => void;
}) {
  const params = node.params || {};
  const leafId = `wpapm-authz-leaf-${path.join('-') || 'root'}`;

  const selectedOption = LEAF_OPTIONS.find((o) => o.type === node.type);
  const selectedLocked = Boolean(selectedOption && !leafAvailable(selectedOption));

  return (
    <div className="wpapm-authz-leaf">
      <select
        value={node.type}
        aria-label={__('Condition type', 'ncdlabs-site-access-policies')}
        onChange={(e) => {
          const nextType = e.target.value as AuthzPredType;
          const next = LEAF_OPTIONS.find((o) => o.type === nextType);
          if (next && !leafAvailable(next)) {
            return;
          }
          onChange(path, pred(nextType, node.type === nextType ? params : {}));
        }}
      >
        {LEAF_OPTIONS.map((o) => {
          const available = leafAvailable(o);
          return (
            <option key={o.type} value={o.type} disabled={!available}>
              {available || !o.feature
                ? o.label
                : `${o.label} (${companionRequirementLabel(o.feature)})`}
            </option>
          );
        })}
      </select>
      {LEAF_OPTIONS.some((o) => o.feature && !leafAvailable(o)) ? (
        <p className="wpapm-field-hint">
          {__('Some condition types need Premium.', 'ncdlabs-site-access-policies')}{' '}
          <LockedEditionPills
            editions={LEAF_OPTIONS.filter((o) => o.feature && !leafAvailable(o)).map((o) => featureTier(o.feature as string))}
          />
        </p>
      ) : null}
      {selectedLocked && selectedOption?.feature ? (
        <p className="wpapm-field-hint">
          {__('This type needs', 'ncdlabs-site-access-policies')}{' '}
          <EditionBadge edition={featureTier(selectedOption.feature)} />
          {' — '}
          {__('pick another type.', 'ncdlabs-site-access-policies')}
        </p>
      ) : null}
      {node.type === 'user_ids' ? (
        <UserMultiSelect
          id={`${leafId}-users`}
          label={__('Users', 'ncdlabs-site-access-policies')}
          value={parseIds(params.ids)}
          onChange={(ids) => onChange(path, pred('user_ids', { ids }))}
        />
      ) : null}
      {node.type === 'access_group_ids' && hasFeature('access_groups') ? (
        <AccessGroupMultiSelect
          id={`${leafId}-groups`}
          label={__('Access groups', 'ncdlabs-site-access-policies')}
          value={parseIds(params.ids)}
          onChange={(ids) => onChange(path, pred('access_group_ids', { ids }))}
        />
      ) : null}
      {node.type === 'roles' ? (
        <RoleMultiSelect
          id={`${leafId}-roles`}
          label={__('Roles', 'ncdlabs-site-access-policies')}
          value={parseStrings(params.roles)}
          onChange={(roles) => onChange(path, pred('roles', { roles }))}
        />
      ) : null}
      {node.type === 'capabilities' ? (
        <input
          aria-label={__('Capabilities', 'ncdlabs-site-access-policies')}
          placeholder={__('edit_posts, manage_options', 'ncdlabs-site-access-policies')}
          value={parseStrings(params.capabilities).join(', ')}
          onChange={(e) => {
            const capabilities = e.target.value
              .split(',')
              .map((r) => r.trim())
              .filter(Boolean);
            onChange(path, pred('capabilities', { capabilities }));
          }}
        />
      ) : null}
      {node.type === 'email_domain' && hasFeature('email_domains') ? (
        <input
          aria-label={__('Email domain', 'ncdlabs-site-access-policies')}
          placeholder={__('example.com', 'ncdlabs-site-access-policies')}
          value={String(params.domain || '')}
          onChange={(e) => onChange(path, pred('email_domain', { domain: e.target.value.trim() }))}
        />
      ) : null}
    </div>
  );
}

function NodeEditor({
  node,
  path,
  onChange,
  onRemove,
}: {
  node: AuthzNode;
  path: number[];
  onChange: (path: number[], next: AuthzNode) => void;
  onRemove: (path: number[]) => void;
}) {
  if (node.op === 'pred') {
    return (
      <div className="wpapm-authz-node">
        <PredEditor node={node} path={path} onChange={onChange} />
        {path.length > 0 ? (
          <Button variant="secondary" type="button" onClick={() => onRemove(path)}>
            {__('Remove', 'ncdlabs-site-access-policies')}
          </Button>
        ) : null}
      </div>
    );
  }

  return (
    <div className={`wpapm-authz-group wpapm-authz-group--${node.op}`}>
      <div className="wpapm-authz-group__head">
        <strong>{node.op.toUpperCase()}</strong>
        {path.length > 0 ? (
          <Button variant="secondary" type="button" onClick={() => onRemove(path)}>
            {__('Remove group', 'ncdlabs-site-access-policies')}
          </Button>
        ) : null}
      </div>
      {node.children.map((child, i) => (
        <NodeEditor
          key={`${path.join('-')}-${i}`}
          node={child}
          path={[...path, i]}
          onChange={onChange}
          onRemove={onRemove}
        />
      ))}
      {node.op !== 'not' ? (
        <div className="wpapm-actions">
          <Button
            variant="secondary"
            type="button"
            onClick={() =>
              onChange(path, {
                ...node,
                children: [...node.children, pred('roles', { roles: ['administrator'] })],
              })
            }
          >
            {__('Add condition', 'ncdlabs-site-access-policies')}
          </Button>
        </div>
      ) : null}
    </div>
  );
}

export function AuthzTreeEditor({ value, onChange, advanced }: Props) {
  const setAt = (path: number[], next: AuthzNode) => onChange(updateAt(value, path, next));
  const dropAt = (path: number[]) => onChange(removeAt(value, path));

  return (
    <div className="wpapm-authz-tree">
      <p className="wpapm-section-lead">{summarizeAuthz(value)}</p>
      {advanced ? (
        <>
          <div className="wpapm-actions">
            <Button variant="secondary" type="button" onClick={() => onChange({ op: 'and', children: [value] })}>
              {__('Wrap AND', 'ncdlabs-site-access-policies')}
            </Button>
            <Button variant="secondary" type="button" onClick={() => onChange({ op: 'or', children: [value] })}>
              {__('Wrap OR', 'ncdlabs-site-access-policies')}
            </Button>
            <Button
              variant="secondary"
              type="button"
              onClick={() => onChange({ op: 'not', children: [value] })}
            >
              {__('Wrap NOT', 'ncdlabs-site-access-policies')}
            </Button>
          </div>
          <NodeEditor node={value} path={[]} onChange={setAt} onRemove={dropAt} />
        </>
      ) : null}
    </div>
  );
}
