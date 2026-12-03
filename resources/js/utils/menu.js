/**
 * Susun menu sidebar untuk user dengan banyak role.
 * Menu role utama tampil apa adanya, menu role lain dikelompokkan di bawahnya.
 */
const HEAD_ROLES = ['head', 'atasan', 'eksekutif', 'it', 'admin'];
const STAFF_ROLES = ['pegawai', 'karyawan', 'employee', 'site'];

const slug = (divisi) => encodeURIComponent(divisi.toLowerCase().replace(/\s+/g, '-'));

/** Menu per divisi: satu tautan jika satu divisi, submenu jika lebih. */
export function divisionItem(item, base, divisions, fallback) {
  if (divisions.length > 1) {
    return {
      ...item,
      href: base,
      subItems: divisions.map((d) => ({ icon: item.icon, label: `${item.label} ${d}`, href: `${base}/${slug(d)}` })),
    };
  }
  return { ...item, href: divisions[0] ? `${base}/${slug(divisions[0])}` : fallback };
}

export function dashboardDivisions(auth) {
  const heads = auth?.head_divisions || [];
  const own = auth?.user?.divisi;
  const roles = auth?.roles || [];
  const includeOwn = own && (!heads.length || roles.includes('eksekutif') || roles.includes('it') || roles.includes('admin'));
  if (includeOwn && !heads.some((d) => d.toLowerCase() === own.toLowerCase())) {
    return [own, ...heads];
  }
  return heads;
}

export function buildMenu(auth, { hrdMenu, headMenu, pegawaiMenu }, icons) {
  const primary = (auth?.user?.role || '').toLowerCase();
  const roles = auth?.roles?.length ? auth.roles : [primary];
  const has = (list) => roles.some((r) => list.includes(r)) || list.includes(primary);

  const groups = [];
  if (has(['admin', 'hrd'])) groups.push({ label: 'Menu HRD', items: hrdMenu });
  // Tidak ada menu khusus head: head memakai menu pegawai, ditambah tautan persetujuan cuti.
  // User yang sudah punya Menu HRD tidak diberi menu pribadi; hanya tautan persetujuan bila ia head.
  const isHead = has(HEAD_ROLES) || (auth?.head_divisions || []).length > 0;
  const approval = isHead
    ? headMenu.flatMap((i) => i.subItems || [i]).filter((i) => i.href === '/head/cuti').map((i) => ({ ...i, label: 'Persetujuan Cuti' }))
    : [];
  if (groups.length) {
    groups[0] = { ...groups[0], items: [...groups[0].items, ...approval] };
  } else if (has(STAFF_ROLES) || isHead) {
    groups.push({ label: 'Menu Pegawai', items: [...pegawaiMenu, ...approval] });
  }
  if (!groups.length) groups.push({ label: 'Menu HRD', items: hrdMenu });

  const flatten = (items) => items.flatMap((i) => i.subItems || [i]);
  const [first, ...others] = groups;
  const menu = [...first.items];
  const seen = new Set(flatten(menu).map((i) => i.href));

  others.forEach((group) => {
    const subItems = flatten(group.items).filter((i) => !seen.has(i.href));
    subItems.forEach((i) => seen.add(i.href));
    if (subItems.length) {
      menu.push({ icon: icons.group, label: group.label, href: `#${group.label}`, subItems });
    }
  });

  // Eksekutif & IT tetap punya akses halaman perizinan HRD
  if (has(['eksekutif', 'it'])) {
    const subItems = flatten(hrdMenu).filter((i) => i.href.startsWith('/perizinan/') && !seen.has(i.href));
    if (subItems.length) {
      menu.push({ icon: icons.group, label: 'Perizinan (HRD)', href: '#perizinan-hrd', subItems });
    }
  }

  if (has(['admin', 'eksekutif', 'it']) && !seen.has('/inventaris')) {
    menu.push({ icon: icons.inventaris, label: 'Inventaris', href: '/inventaris' });
  }

  return menu;
}
