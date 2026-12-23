(function () {
  // Preview navigation uses real, independently addressable pages.
  var pages = { home: 'index.html', cat: 'category.html', prod: 'product.html', mob: 'mobile.html' };
  document.querySelectorAll('#bar button').forEach(function (b) {
    b.addEventListener('click', function () {
      window.location.href = pages[b.dataset.pg];
    });
  });
  document.addEventListener('click', function (e) {
    var a = e.target.closest('a'); if (!a) return;
    var h = a.getAttribute('href') || '';
    // Unimplemented links remain placeholders, as in the supplied reference.
    if (h === '#' || /\.dc\.html/.test(h)) e.preventDefault();
  });
  // Only the product-detail page contains these controls.
  if (!document.getElementById('p-price')) return;
  var oldBy = { '82/190': 329, '90/200': 359, '120/200': 479, '140/200': 539, '160/200': 599, '180/200': 669 };
  var size = '160/200', qty = 1, added = false;
  function money(n) { var s = n.toFixed(2).split('.'); return s[0].replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ',' + s[1] + ' €'; }
  function draw() {
    var old = oldBy[size], price = Math.round(old * 75) / 100;
    document.getElementById('p-price').textContent = money(price);
    document.getElementById('p-old').textContent = money(old);
    document.getElementById('p-installment').textContent = money(price / 12);
    document.getElementById('p-save').textContent = 'Спестявате ' + money(old - price) + ' · цена за размер ' + size + ', с ДДС';
    document.getElementById('p-qty').textContent = qty;
    document.getElementById('p-add-txt').textContent = added ? 'Добавено в количката' : 'Купи';
    document.querySelectorAll('.szb').forEach(function (b) {
      var on = b.dataset.size === size;
      b.setAttribute('aria-pressed', String(on));
      b.style.background = on ? '#1d3557' : '#ffffff'; b.style.color = on ? '#ffffff' : '#222222'; b.style.borderColor = on ? '#1d3557' : '#b5b5b5';
    });
  }
  document.querySelectorAll('.szb').forEach(function (b) { b.addEventListener('click', function () { size = b.dataset.size; added = false; draw(); }); });
  document.getElementById('p-dec').addEventListener('click', function () { qty = Math.max(1, qty - 1); added = false; draw(); });
  document.getElementById('p-inc').addEventListener('click', function () { qty += 1; added = false; draw(); });
  document.getElementById('p-add').addEventListener('click', function () { added = true; draw(); });
  draw();
})();
