const { API_BASE_URL: STAGING_API } = require('./src/api/environment');

module.exports = ({ config }) => {
  const variant = (process.env.APP_VARIANT || 'staging').trim();
  if (variant !== 'staging') {
    throw new Error('Checkout ini khusus staging; gunakan source production untuk APP_VARIANT production.');
  }

  const apiUrl = process.env.EXPO_PUBLIC_API_BASE_URL?.trim().replace(/\/+$/, '');
  if (apiUrl && apiUrl !== STAGING_API) {
    throw new Error(`Staging API harus ${STAGING_API}; periksa EXPO_PUBLIC_API_BASE_URL.`);
  }

  return {
    ...config,
    extra: { ...config.extra, environment: 'staging', apiBaseUrl: STAGING_API },
  };
};
