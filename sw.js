self.addEventListener('push', function(event) {
  let payload = {};
  try {
    payload = event.data ? event.data.json() : {};
  } catch (e) {
    payload = { title: 'Notification', body: event.data ? event.data.text() : 'You have something new.' };
  }

  const title = payload.title || 'Deadline Reminder';
  const options = {
    body: payload.body || 'You have a deadline coming up.',
    icon: payload.icon || '/assets/images/bell.png',
    data: payload.data || {}
  };

  event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', function(event) {
  event.notification.close();
  event.waitUntil(clients.openWindow('/deadlines.php'));
});
