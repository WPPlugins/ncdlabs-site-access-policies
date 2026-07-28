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
        return 'Anyone who completes authentication';
      case 'any_logged_in':
        return 'Any logged-in user';
      case 'password_holder':
        return 'Password holder';
      case 'passkey_holder':
        return 'Passkey holder';
      case 'user_ids':
        return `User in {${((p.ids as number[]) || []).join(',')}}`;
      case 'roles':
        return `Role in {${((p.roles as string[]) || []).join(',')}}`;
      case 'capabilities':
        return `Capability in {${((p.capabilities as string[]) || []).join(',')}}`;
      case 'access_group_ids':
        return `Access group in {${((p.ids as number[]) || []).join(',')}}`;
      case 'email_domain':
        return 'Approved email domain';
      case 'authorized_user_record':
        return 'Authorized user record';
      default:
        return node.type;
    }
  }
  if (node.op === 'not') {
    return `NOT (${summarizeAuthz(node.children[0])})`;
  }
  const join = node.op === 'and' ? ' AND ' : ' OR ';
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
