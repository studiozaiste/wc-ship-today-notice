(function () {

  function pad(n) {
    return n < 10 ? "0" + n : "" + n;
  }

  function formatTime(sec, labels) {
    var h = Math.floor(sec / 3600);
    var m = Math.floor((sec % 3600) / 60);
    var s = sec % 60;

    return (
      pad(h) + labels.h + " " +
      pad(m) + labels.m + " " +
      pad(s) + labels.s
    );
  }

  function startCountdown(wrapper, secondsLeft, labels) {
    var tokenEl = wrapper.querySelector(".wc-ship-today-countdown");
    if (!tokenEl) return;

    tokenEl.textContent = formatTime(secondsLeft, labels);

    var interval = setInterval(function () {
      secondsLeft--;

      if (secondsLeft <= 0) {
        clearInterval(interval);
        tokenEl.textContent = formatTime(0, labels);
        wrapper.classList.remove("wc-ship-today-notice--loading", "wc-ship-today-notice--before");
        wrapper.classList.add("wc-ship-today-notice--after");
        return;
      }

      tokenEl.textContent = formatTime(secondsLeft, labels);
    }, 1000);
  }

  function renderNotice(wrapper, data) {
    // Check if widget should be hidden
    if (data.shouldHide) {
      wrapper.style.display = "none";
      wrapper.classList.remove("wc-ship-today-notice--loading");
      wrapper.classList.add("wc-ship-today-notice--hidden");
      return;
    }

    var html = data.html || "";
    var labels = data.labels || { h: "h", m: "min", s: "s" };

    // replace token
    html = html.replace(
      "{countdown}",
      '<span class="wc-ship-today-countdown"></span>'
    );

    wrapper.innerHTML = html;
    wrapper.classList.remove("wc-ship-today-notice--loading");

    // if countdown is relevant (before cutoff + shipping today)
    if (data.shippingPossibleToday && data.beforeCutoff) {
      startCountdown(wrapper, data.secondsLeft, labels);
      wrapper.classList.add("wc-ship-today-notice--before");
    } else {
      wrapper.classList.add("wc-ship-today-notice--after");
    }
  }

  function fetchNotice(wrapper) {
    var form = new FormData();
    form.append("action", "wc_ship_today_notice_get");
    form.append("nonce", (window.WcShipTodayNotice && WcShipTodayNotice.nonce) || "");

    fetch((WcShipTodayNotice && WcShipTodayNotice.ajaxUrl) || "/wp-admin/admin-ajax.php", {
      method: "POST",
      credentials: "same-origin",
      body: form
    })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res || !res.success) throw new Error("Bad response");
        renderNotice(wrapper, res.data);
      })
      .catch(function () {
        wrapper.textContent = "—";
        wrapper.classList.remove("wc-ship-today-notice--loading");
      });
  }

  document.addEventListener("DOMContentLoaded", function () {
    document.querySelectorAll(".wc-ship-today-notice").forEach(fetchNotice);
  });

})();
