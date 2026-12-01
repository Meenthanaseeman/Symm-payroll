// Small helpers: copy buttons, shrink photos before upload, keep scroll position after a form post.
(function () {
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-copy]');
    if (!b) return;
    e.preventDefault();
    var t = b.getAttribute('data-copy'), old = b.textContent;
    var done = function () { b.textContent = 'คัดลอกแล้ว ✓'; setTimeout(function () { b.textContent = old; }, 1500); };
    if (navigator.clipboard) navigator.clipboard.writeText(t).then(done, function () { prompt('คัดลอกข้อความนี้', t); });
    else prompt('คัดลอกข้อความนี้', t);
  });

  // Resize bill photos to max 1600px JPEG before upload (free hosting has small upload limits)
  document.querySelectorAll('input[type=file][data-shrink]').forEach(function (inp) {
    inp.addEventListener('change', function () {
      var f = inp.files && inp.files[0];
      if (!f || !/^image\//.test(f.type) || !window.DataTransfer) return;
      var img = new Image(), u = URL.createObjectURL(f);
      img.onload = function () {
        var s = Math.min(1, 1600 / Math.max(img.width, img.height));
        var c = document.createElement('canvas');
        c.width = Math.round(img.width * s); c.height = Math.round(img.height * s);
        c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
        c.toBlob(function (blob) {
          if (!blob) return;
          var dt = new DataTransfer();
          dt.items.add(new File([blob], 'bill.jpg', { type: 'image/jpeg' }));
          inp.files = dt.files;
        }, 'image/jpeg', 0.8);
        URL.revokeObjectURL(u);
      };
      img.src = u;
    });
  });

  // Remember scroll position across the post-redirect of tap-to-update buttons
  var key = 'scroll:' + location.pathname + location.search;
  try {
    var y = sessionStorage.getItem(key);
    if (y) { window.scrollTo(0, +y); sessionStorage.removeItem(key); }
    document.addEventListener('submit', function (e) { if (e.target.hasAttribute('data-keep')) sessionStorage.setItem(key, window.scrollY); });
  } catch (err) {}
})();
