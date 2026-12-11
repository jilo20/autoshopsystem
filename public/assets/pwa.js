if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('service-worker.js').catch(error => {
        console.warn('Auto Repair Shop offline support could not start.', error);
    });
}
