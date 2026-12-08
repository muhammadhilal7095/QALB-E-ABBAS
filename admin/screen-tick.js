/* Timer for the live screen page: timers in a worker keep running when the page is behind the TradingView window. */
onmessage = function (e) { setTimeout(function () { postMessage(e.data); }, e.data.ms); };
