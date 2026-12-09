import { useCallback, useEffect, useRef, useState } from 'react';
import * as Location from 'expo-location';
import * as SecureStore from 'expo-secure-store';
import { useAuth } from '../context/AuthContext';
import { canTrackLocation } from '../utils/roles';
import { logEvent } from '../utils/diagnosticLogger';
import { isBackgroundTrackingActive } from '../utils/backgroundTracker';
import { locationPingScheduler, submitRoutineLocation } from '../utils/locationPingScheduler';

export const useLocationTracker = () => {
  const { user, locationConsentGranted, backgroundTrackingEnabled } = useAuth();
  const [location, setLocation] = useState(null);
  const [errorMsg, setErrorMsg] = useState(null);
  const [isTracking, setIsTracking] = useState(false);
  const subscriptionRef = useRef(null);

  const canTrack = canTrackLocation(user);

  const stopTracking = useCallback(() => {
    if (subscriptionRef.current) {
      subscriptionRef.current.remove();
      subscriptionRef.current = null;
    }
    setIsTracking(false);
  }, []);

  const pingLocation = useCallback(async (loc) => {
    if (!canTrack || !locationConsentGranted) {
      return;
    }

    try {
      if (await isBackgroundTrackingActive()) return;
      await submitRoutineLocation(user.id, loc);
    } catch (e) {
      logEvent('tracking.foreground_ping_failed', { status: e.response?.status, error_code: e.code });
    }
  }, [canTrack, locationConsentGranted, user?.id]);

  const startTracking = useCallback(async () => {
    if (!canTrack || !locationConsentGranted) {
      stopTracking();
      return null;
    }

    const consent = await SecureStore.getItemAsync(`background_location_consent_${user?.id}`);
    if (consent !== 'accepted') {
      return null;
    }

    // Home only needs tracking status; the background task already owns GPS.
    if (backgroundTrackingEnabled && await isBackgroundTrackingActive()) {
      subscriptionRef.current?.remove();
      subscriptionRef.current = null;
      setIsTracking(true);
      return null;
    }

    if (subscriptionRef.current) {
      return subscriptionRef.current;
    }

    const { status } = await Location.requestForegroundPermissionsAsync();
    if (status !== 'granted') {
      setErrorMsg('Izin lokasi ditolak.');
      setIsTracking(false);
      return null;
    }

    setErrorMsg(null);
    setIsTracking(true);
    await locationPingScheduler.start(String(user.id));

    const subscription = await Location.watchPositionAsync(
      {
        accuracy: Location.Accuracy.Balanced,
        timeInterval: 60000 + Math.floor(Math.random() * 15000),
        distanceInterval: 0,
      },
      (newLocation) => {
        setLocation(newLocation);
        pingLocation(newLocation);
      }
    );

    subscriptionRef.current = subscription;
    return subscription;
  }, [backgroundTrackingEnabled, canTrack, locationConsentGranted, pingLocation, stopTracking, user?.id]);

  useEffect(() => {
    if (!canTrack || !locationConsentGranted) {
      stopTracking();
    }
  }, [canTrack, locationConsentGranted, stopTracking]);

  useEffect(() => stopTracking, [stopTracking]);

  return { location, errorMsg, isTracking, startTracking, stopTracking };
};
