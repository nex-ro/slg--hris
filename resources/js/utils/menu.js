/**
 * Susun menu sidebar untuk user dengan banyak role.
 * Menu role utama tampil apa adanya, menu role lain dikelompokkan di bawahnya.
 */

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

export function buildMenu(auth, { hrdMenu, pegawaiMenu }, icons) {
  const primary = (auth?.user?.role || '').toLowerCase();
  const roles = auth?.roles?.length ? auth.roles : [primary];
  const has = (list) => roles.some((r) => list.includes(r)) || list.includes(primary);

  const groups = [];
  if (has(['admin', 'hrd'])) groups.push({ label: 'Menu HRD', items: hrdMenu });
  // Tidak ada menu khusus head. Head, SPV, Manager, dan penyetuju lain memakai menu pegawai,
  // dengan "Izin Cuti" mengarah ke halaman yang bisa mengajukan sekaligus menyetujui.
  // Admin menyetujui cuti lewat Kelola Cuti.
  const approver = Boolean(auth?.bisa_menyetujui_cuti) && !has(['admin']);
  let ownMenu = approver
    ? pegawaiMenu.map((i) => (i.href === '/pegawai/cuti' ? { ...i, href: '/head/cuti' } : i))
    : pegawaiMenu;
  // Head melihat absensi divisinya. User dengan Menu HRD sudah punya absensi seluruh divisi.
  const leads = (auth?.head_divisions || []).length > 0 || has(['head', 'atasan', 'eksekutif', 'it']);
  const divisions = leads && !has(['admin', 'hrd']) ? dashboardDivisions(auth) : [];
  if (divisions.length) {
    const absenSaya = ownMenu.findIndex((i) => i.href.startsWith('/pegawai/absensi'));
    const item = divisionItem(
      { icon: ownMenu[absenSaya]?.icon, label: 'Absensi Divisi' }, '/absensi/list', divisions, '/absensi/list',
    );
    ownMenu = [...ownMenu.slice(0, absenSaya + 1), item, ...ownMenu.slice(absenSaya + 1)];
  }
  if (!groups.length) {
    // Termasuk role selain admin/HRD (spv, manager, dan role buatan sendiri)
    groups.push({ label: 'Menu Pegawai', items: ownMenu });
  } else if (!has(['admin'])) {
    // HRD juga pegawai: absen, sakit, izin, dan cuti miliknya sendiri
    groups.push({ label: 'Menu Saya', items: ownMenu.filter((i) => i.href !== '/dashboard') });
  }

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
