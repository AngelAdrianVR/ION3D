import { createDiscreteApi } from 'naive-ui';

export const NOTIFICATION_DURATION = 3000;

const { notification: naiveNotification } = createDiscreteApi(['notification']);

const withDuration = (method) => (options = {}) =>
    method({ ...options, duration: NOTIFICATION_DURATION });

export const notification = {
    success: withDuration(naiveNotification.success),
    info: withDuration(naiveNotification.info),
    warning: withDuration(naiveNotification.warning),
    error: withDuration(naiveNotification.error),
};
