/* WMS app.js — minimal stub */
(function(){
  // Confirm dialogs
  document.addEventListener('click', function(e){
    var btn = e.target.closest('[data-confirm]');
    if(btn && !confirm(btn.dataset.confirm)){e.preventDefault();}
  });
  // _method override forms (PUT/DELETE)
  document.addEventListener('submit', function(e){
    var f = e.target;
    var m = f.querySelector('input[name="_method"]');
    if(m) f.method = 'POST';
  });
})();
