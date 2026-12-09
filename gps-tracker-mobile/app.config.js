const { API_BASE_URL: PRODUCTION_API } = require('./src/api/environment');

module.exports = ({ config }) => {
  const variant = (process.env.APP_VARIANT || 'production').trim();
  if (variant !== 'production') {
    throw new Error('Checkout ini khusus production; gunakan source staging untuk APP_VARIANT staging.');
  }
  const apiUrl = process.env.EXPO_PUBLIC_API_BASE_URL?.trim().replace(/\/+$/, '');
  if (apiUrl && apiUrl !== PRODUCTION_API) {
    throw new Error(`Production API harus ${PRODUCTION_API}; periksa EXPO_PUBLIC_API_BASE_URL.`);
  }
  return {
    ...config,
    extra: { ...config.extra, environment: 'production', apiBaseUrl: PRODUCTION_API },
  };
};
