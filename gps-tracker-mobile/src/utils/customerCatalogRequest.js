export const buildCustomerCatalogParams = ({
  keyword = '', nextPage = 1, pageSize = 25, coords = null, refresh = false,
} = {}) => {
  const params = { page: nextPage, per_page: pageSize };
  if (Number.isFinite(coords?.latitude) && Number.isFinite(coords?.longitude)) {
    params.latitude = coords.latitude;
    params.longitude = coords.longitude;
  }
  if (keyword.trim()) params.search = keyword.trim();
  if (refresh && nextPage === 1) params.refresh = 1;
  return params;
};

export const getCustomerCatalogNotice = (sync) => {
  if (!['failed', 'busy', 'cooldown', 'unavailable'].includes(sync?.status)) return '';
  if (typeof sync.message === 'string' && sync.message.trim()) return sync.message.trim();
  if (sync.status === 'busy') return 'Pembaruan customer sedang berjalan. Daftar terakhir ditampilkan.';
  if (sync.status === 'cooldown') return 'Daftar terakhir ditampilkan. Coba sinkronkan kembali sebentar lagi.';
  return 'Pembaruan SAP belum berhasil. Daftar customer terakhir tetap ditampilkan.';
};
