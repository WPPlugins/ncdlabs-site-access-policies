import { __, sprintf } from './i18n';
export type AuthzPredType =
  | 'allow_all'
  | 'any_logged_in'
  | 'user_ids'
  | 'roles'
  | 'capabilities'
  | 'access_group_ids'
  | 'email_domain'
  | 'password_holder'
  | 'passkey_holder'
  | 'authorized_user_record';

export type AuthzNode =
  | { op: 'pred'; type: AuthzPredType; params?: Record<string, unknown> }
  | { op: 'and' | 'or'; children: AuthzNode[] }
  | { op: 'not'; children: [AuthzNode] };

export function pred(type: AuthzPredType, params: Record<string, unknown> = {}): AuthzNode {
  return { op: 'pred', type, params };
}

export function summarizeAuthz(node: AuthzNode): string {
  if (node.op === 'pred') {
    const p = node.params || {};
    switch (node.type) {
      case 'allow_all':
        return __('Anyone who completes authentication', 'ncdlabs-site-access-policies');
      case 'any_logged_in':
        return __('Any logged-in user', 'ncdlabs-site-access-policies');
      case 'password_holder':
        return __('Password holder', 'ncdlabs-site-access-policies');
      case 'passkey_holder':
        return __('Passkey holder', 'ncdlabs-site-access-policies');
      case 'user_ids':
        return sprintf(
          /* translators: %s: comma-separated user IDs */
          __('User in {%s}', 'ncdlabs-site-access-policies'),
          ((p.ids as number[]) || []).join(',')
        );
      case 'roles':
        return sprintf(
          /* translators: %s: comma-separated role slugs */
          __('Role in {%s}', 'ncdlabs-site-access-policies'),
          ((p.roles as string[]) || []).join(',')
        );
      case 'capabilities':
        return sprintf(
          /* translators: %s: comma-separated capabilities */
          __('Capability in {%s}', 'ncdlabs-site-access-policies'),
          ((p.capabilities as string[]) || []).join(',')
        );
      case 'access_group_ids':
        return sprintf(
          /* translators: %s: comma-separated access group IDs */
          __('Access group in {%s}', 'ncdlabs-site-access-policies'),
          ((p.ids as number[]) || []).join(',')
        );
      case 'email_domain':
        return __('Approved email domain', 'ncdlabs-site-access-policies');
      case 'authorized_user_record':
        return __('Authorized user record', 'ncdlabs-site-access-policies');
      default:
        return node.type;
    }
  }
  if (node.op === 'not') {
    return sprintf(
      /* translators: %s: nested authorization rule summary */
      __('NOT (%s)', 'ncdlabs-site-access-policies'),
      summarizeAuthz(node.children[0])
    );
  }
  const join =
    node.op === 'and'
      ? __(' AND ', 'ncdlabs-site-access-policies')
      : __(' OR ', 'ncdlabs-site-access-policies');
  return `(${node.children.map(summarizeAuthz).join(join)})`;
}

const SIMPLE_PRED_TYPES = new Set<AuthzPredType>([
  'allow_all',
  'any_logged_in',
  'user_ids',
  'roles',
  'capabilities',
]);

export function fromLegacySimple(input: {
  mode: string;
  roles: string[];
  capabilities: string[];
  users: number[];
  match?: 'any' | 'all';
}): AuthzNode {
  if (input.mode === 'allow_all') return pred('allow_all');
  if (input.mode === 'any_logged_in') return pred('any_logged_in');
  const leaves: AuthzNode[] = [];
  if (input.users.length) leaves.push(pred('user_ids', { ids: input.users }));
  if (input.roles.length) leaves.push(pred('roles', { roles: input.roles }));
  if (input.capabilities.length) leaves.push(pred('capabilities', { capabilities: input.capabilities }));
  if (!leaves.length) return pred('authorized_user_record');
  if (leaves.length === 1) return leaves[0];
  return { op: input.match === 'all' ? 'and' : 'or', children: leaves };
}

export function authzPayload(tree: AuthzNode, legacyMode = 'default_deny') {
  return {
    version: 2,
    tree,
    mode: legacyMode,
  };
}

/** True when the tree can be edited safely via the simple Who form without data loss. */
export function isSimpleCompatible(node: AuthzNode): boolean {
  if (node.op === 'pred') return SIMPLE_PRED_TYPES.has(node.type);
  if (node.op === 'not') return false;
  return node.children.every((c) => c.op === 'pred' && SIMPLE_PRED_TYPES.has(c.type));
}
