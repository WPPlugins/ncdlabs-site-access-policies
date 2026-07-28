import type { AuthzNode, AuthzPredType } from '../lib/authzTree';
import { pred, summarizeAuthz } from '../lib/authzTree';
import { companionRequirementLabel, hasFeature } from '../lib/features';
import { Button } from './ui/Button';
import { UserMultiSelect } from './ui/UserMultiSelect';
import { RoleMultiSelect } from './ui/RoleMultiSelect';
import { AccessGroupMultiSelect } from './ui/AccessGroupMultiSelect';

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
  { type: 'allow_all', label: 'Anyone who completes authentication' },
  { type: 'any_logged_in', label: 'Any logged-in user' },
  { type: 'user_ids', label: 'Selected users' },
  { type: 'roles', label: 'Roles' },
  { type: 'capabilities', label: 'Capabilities' },
  { type: 'password_holder', label: 'Password holder' },
  { type: 'passkey_holder', label: 'Passkey holder' },
  { type: 'authorized_user_record', label: 'Authorized user record' },
  { type: 'email_domain', label: 'Email domain', feature: 'email_domains' },
  { type: 'access_group_ids', label: 'Access groups', feature: 'access_groups' },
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
        aria-label="Condition type"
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
      {selectedLocked && selectedOption?.feature ? (
        <p className="wpapm-field-hint">
          Not in Free — needs {companionRequirementLabel(selectedOption.feature)}, or pick another type.
        </p>
      ) : null}
      {node.type === 'user_ids' ? (
        <UserMultiSelect
          id={`${leafId}-users`}
          label="Users"
          value={parseIds(params.ids)}
          onChange={(ids) => onChange(path, pred('user_ids', { ids }))}
        />
      ) : null}
      {node.type === 'access_group_ids' && hasFeature('access_groups') ? (
        <AccessGroupMultiSelect
          id={`${leafId}-groups`}
          label="Access groups"
          value={parseIds(params.ids)}
          onChange={(ids) => onChange(path, pred('access_group_ids', { ids }))}
        />
      ) : null}
      {node.type === 'roles' ? (
        <RoleMultiSelect
          id={`${leafId}-roles`}
          label="Roles"
          value={parseStrings(params.roles)}
          onChange={(roles) => onChange(path, pred('roles', { roles }))}
        />
      ) : null}
      {node.type === 'capabilities' ? (
        <input
          aria-label="Capabilities"
          placeholder="edit_posts, manage_options"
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
          aria-label="Email domain"
          placeholder="example.com"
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
            Remove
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
            Remove group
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
            Add condition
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
              Wrap AND
            </Button>
            <Button variant="secondary" type="button" onClick={() => onChange({ op: 'or', children: [value] })}>
              Wrap OR
            </Button>
            <Button
              variant="secondary"
              type="button"
              onClick={() => onChange({ op: 'not', children: [value] })}
            >
              Wrap NOT
            </Button>
          </div>
          <NodeEditor node={value} path={[]} onChange={setAt} onRemove={dropAt} />
        </>
      ) : null}
    </div>
  );
}
