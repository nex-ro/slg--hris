import { usePage } from '@inertiajs/react';

/**
 * Hook helper untuk mengecek role & permission user di komponen React (Inertia).
 * Contoh penggunaan:
 *   const { can, hasRole } = usePermission();
 *   if (can('dinas-luar.approve.hrd')) { ... }
 */
export function usePermission() {
  const { auth = {} } = usePage().props;
  const permissions = auth.permissions || [];
  const roles = auth.roles || [];
  const fallbackRole = (auth.user?.role || '').toLowerCase();

  const can = (permission) => {
    if (roles.includes('admin') || fallbackRole === 'admin') return true;
    return permissions.includes(permission);
  };

  const hasRole = (role) => {
    const target = role.toLowerCase();
    return roles.includes(target) || fallbackRole === target;
  };

  const hasAnyRole = (targetRoles = []) => {
    return targetRoles.some((r) => hasRole(r));
  };

  return { can, hasRole, hasAnyRole, roles, permissions };
}
