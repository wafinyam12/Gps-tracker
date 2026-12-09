import * as SecureStore from 'expo-secure-store';
import * as Crypto from 'expo-crypto';
import apiClient from '../api/client';
import { createLocationPingScheduler } from './locationPingSchedulerCore';
import { logEvent } from './diagnosticLogger';
import { canTrackLocation } from './roles';

export const locationPingScheduler = createLocationPingScheduler({
  storage: {
    getItem: (key) => SecureStore.getItemAsync(key),
    setItem: (key, value) => SecureStore.setItemAsync(key, value),
    removeItem: (key) => SecureStore.deleteItemAsync(key),
  },
  createUuid: () => Crypto.randomUUID(),
  send: async (payload, ownerId) => {
    const raw = await SecureStore.getItemAsync('user_data');
    const user = raw ? JSON.parse(raw) : null;
    const consent = await SecureStore.getItemAsync(`background_location_consent_${ownerId}`);
    if (!canTrackLocation(user) || String(user.id) !== String(ownerId) || consent !== 'accepted') {
      const error = new Error('Pelacakan lokasi tidak diizinkan.');
      error.response = { status: 403 };
      throw error;
    }
    const response = await apiClient.post('/location/ping', payload, {
      offlineOwnerUserId: ownerId, timeout: 10000,
    });
    if (response.data?.success !== true || !Number.isInteger(response.data?.data?.ping_id)) {
      const error = new Error('Respons ping lokasi tidak valid.');
      error.response = { status: 502 };
      throw error;
    }
  },
});

export const submitRoutineLocation = async (ownerId, location) => {
  await locationPingScheduler.offer(String(ownerId), location);
  const result = await locationPingScheduler.flush(String(ownerId));
  if (result.status === 'retry_scheduled' || result.status === 'dropped') {
    logEvent('tracking.ping_delivery', {
      result: result.status, status: result.response_status,
      retry_count: result.retry_count, error_code: result.error_code,
    });
  }
  return result;
};
