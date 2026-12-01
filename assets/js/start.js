// Starts the website after all other scripts are loaded.
'use strict';

(async () => {
  if (location.protocol === 'file:') {
    notify('Do not double-click index.html. Start Apache and MySQL in XAMPP, then open http://localhost/cba/');
    showView('homeView');
    return;
  }
  try {
    const { user } = await api('me');
    if (user) await enter(user); else showHome();
  } catch (error) {
    showHome();
    notify(error.message);
  }
})();
