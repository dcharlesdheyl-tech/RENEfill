// One-tap reorder banner and Auto-refill (scheduled delivery) section. Works with auth.js.
(function(){
if(window.__refillLoaded)return;window.__refillLoaded=true;
var $=function(s){return document.querySelector(s)};
var DAYS=[['Mon','Monday'],['Tue','Tuesday'],['Wed','Wednesday'],['Thu','Thursday'],['Fri','Friday'],['Sat','Saturday'],['Sun','Sunday']];
var FULL={};DAYS.forEach(function(d){FULL[d[0]]=d[1]});
var user=null,userKey='',P=[],sub=null,cart={};
var css=document.createElement('link');css.rel='stylesheet';css.href='refill.css';document.head.appendChild(css);

function esc(s){return String(s).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]})}
function peso(n){return '₱'+Number(n).toLocaleString('en-PH')}
function api(url,body){
 var o=body?{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(body)}:{};
 return fetch(url,o).then(function(r){return r.text().then(function(t){
  var j;try{j=JSON.parse(t)}catch(e){throw new Error('Server error. Open the page through XAMPP (http://localhost/...).')}
  if(!r.ok)throw new Error(j.error||'Request failed');return j})});
}
function toast(m){var t=$('#toast');if(!t)return;t.textContent=m;t.classList.add('show');clearTimeout(t._t);t._t=setTimeout(function(){t.classList.remove('show')},3500)}

/* ---------- One-tap reorder ---------- */
var banner=document.createElement('div');banner.className='reorder';banner.hidden=true;
var og=$('#order .order-grid');og.parentNode.insertBefore(banner,og);
function loadReorder(){
 if(!user){banner.hidden=true;return}
 api('api/reorder.php?action=preview').then(function(d){
  var l=d.last;if(!l||!l.items.length){banner.hidden=true;return}
  banner.innerHTML='<div><b>Order again</b><p>'+l.items.map(function(i){return i.qty+' × '+esc(i.name)}).join(', ')+'</p>'+
   '<small>'+esc(l.address)+' · '+esc(l.slot)+' · '+esc(l.payment)+' · about '+peso(l.total)+'</small></div>'+
   '<button class="btn" type="button">Reorder now</button>';
  banner.hidden=false;
  banner.querySelector('button').onclick=function(){
   var b=this;b.disabled=true;
   api('api/reorder.php?action=place',{}).then(function(r){
    toast('Order '+r.order_no+' placed. Total '+peso(r.total));
    $('#oid').value=r.order_no;
    $('#tform').dispatchEvent(new Event('submit',{cancelable:true,bubbles:true}));
    $('#track').scrollIntoView({behavior:'smooth'});
    if(window.__authRefreshOrders)setTimeout(window.__authRefreshOrders,600);
    loadReorder();
   }).catch(function(e){toast(e.message)}).then(function(){b.disabled=false});
  };
 }).catch(function(){banner.hidden=true});
}

/* ---------- Auto-refill ---------- */
var sec=document.createElement('section');sec.id='autorefill';
var tr=$('#track');tr.parentNode.insertBefore(sec,tr);
var about=document.querySelector('nav div a[href="#system"]');
if(about){var nl=document.createElement('a');nl.href='#autorefill';nl.textContent='Auto-refill';about.insertAdjacentElement('afterend',nl)}

var LEAD='<p class="lead">Never run out of water. Choose your delivery days once, for example every Monday and Thursday, and we create the order for you each time.</p>';
function renderSection(){
 if(!user){
  sec.innerHTML='<div class="wrap"><h2>Auto-refill</h2>'+LEAD+'<div class="panel" style="max-width:520px"><p style="margin:0">Log in or register to set up your delivery schedule.</p><button class="btn" type="button" id="rfLogin">Log in</button></div></div>';
  $('#rfLogin').onclick=function(){var a=document.querySelector('nav a[href="#login"]');if(a)a.click()};
  return;
 }
 sec.innerHTML='<div class="wrap"><h2>Auto-refill</h2>'+LEAD+
  '<div class="rf-grid"><div class="panel rf-now" id="rfNow"></div>'+
  '<form class="panel" id="rfForm" novalidate><h3 id="rfTitle">Set up auto-refill</h3>'+
  '<p class="rf-label">Delivery days</p><div class="days" id="rfDays"></div>'+
  '<p class="rf-label">Items for each delivery</p><div class="rf-items" id="rfItems"></div>'+
  '<label for="rfSlot">Delivery time</label><select id="rfSlot"></select>'+
  '<label for="rfPay">Payment</label><select id="rfPay"></select>'+
  '<label for="rfAddr">Delivery address</label><textarea id="rfAddr" rows="2"></textarea>'+
  '<div class="row total"><span>Each delivery</span><span id="rfTot">₱0</span></div>'+
  '<p class="err" id="rfErr" role="alert"></p><button class="btn" type="submit">Save auto-refill</button>'+
  '<p class="rf-note">New or changed schedules start tomorrow. Delivery is free for 5 or more gallons.</p></form></div></div>';
 $('#rfSlot').innerHTML=$('#slot').innerHTML;$('#rfPay').innerHTML=$('#pay').innerHTML;
 $('#rfAddr').value=user.address||'';
 DAYS.forEach(function(d){
  var l=document.createElement('label');l.innerHTML='<input type="checkbox" value="'+d[0]+'"><span title="'+d[1]+'">'+d[0]+'</span>';
  $('#rfDays').appendChild(l);
 });
 cart={};
 P.forEach(function(x){
  var el=document.createElement('div');el.className='item';
  el.innerHTML='<div class="info"><b>'+esc(x.name)+'</b><span>'+peso(x.p)+'</span></div><div class="qty"><button type="button" aria-label="Remove one '+esc(x.name)+'">−</button><output id="rq-'+x.id+'">0</output><button type="button" aria-label="Add one '+esc(x.name)+'">+</button></div>';
  var b=el.querySelectorAll('button');
  b[0].onclick=function(){setQty(x.id,-1)};b[1].onclick=function(){setQty(x.id,1)};
  $('#rfItems').appendChild(el);
 });
 $('#rfForm').addEventListener('submit',save);
 loadSub();
}
function setQty(id,d){cart[id]=Math.max(0,Math.min(50,(cart[id]||0)+d));$('#rq-'+id).textContent=cart[id];calcTot()}
function calcTot(){
 var s=0,g=0;P.forEach(function(x){var q=cart[x.id]||0;s+=q*x.p;if(+x.g)g+=q});
 $('#rfTot').textContent=peso(s+(s>0&&g<5?20:0));
}
function fillForm(){
 if(!sub)return;
 $('#rfTitle').textContent='Change your auto-refill';
 document.querySelectorAll('#rfDays input').forEach(function(c){c.checked=sub.days.indexOf(c.value)>-1});
 cart={};P.forEach(function(x){cart[x.id]=0;$('#rq-'+x.id).textContent=0});
 sub.items.forEach(function(i){cart[i.product_id]=i.qty;var o=$('#rq-'+i.product_id);if(o)o.textContent=i.qty});
 $('#rfSlot').value=sub.slot;$('#rfPay').value=sub.payment;$('#rfAddr').value=sub.address;
 calcTot();
}
function renderNow(){
 var n=$('#rfNow');if(!n)return;
 if(!sub){n.innerHTML='<h3>Your auto-refill</h3><p>No schedule yet. Pick your days and items, then save.</p>';return}
 n.innerHTML='<h3>Your auto-refill <span class="rf-badge'+(sub.active?'':' off')+'">'+(sub.active?'Active':'Paused')+'</span></h3>'+
  '<p>Every <b>'+sub.days.map(function(d){return FULL[d]}).join(', ')+'</b></p>'+
  '<ul>'+sub.items.map(function(i){return '<li>'+i.qty+' × '+esc(i.name)+'</li>'}).join('')+'</ul>'+
  '<p>'+esc(sub.slot)+' · '+esc(sub.payment)+' · about '+peso(sub.total)+' each</p>'+
  '<p>'+esc(sub.address)+'</p>'+
  '<p class="rf-next">'+(sub.active?(sub.next_delivery?'Next delivery: '+esc(sub.next_delivery):'Next delivery: not scheduled'):'Paused. No deliveries will be made.')+'</p>'+
  '<div class="rf-actions"><button class="btn ghost" type="button" id="rfToggle">'+(sub.active?'Pause':'Resume')+'</button>'+
  '<button class="btn ghost" type="button" id="rfStop">Stop auto-refill</button></div>';
 $('#rfToggle').onclick=function(){
  api('api/subscription.php?action=toggle',{active:!sub.active}).then(function(d){sub=d.subscription;renderNow();toast(sub.active?'Auto-refill resumed. It starts tomorrow.':'Auto-refill paused.')}).catch(function(e){toast(e.message)});
 };
 $('#rfStop').onclick=function(){
  if(!confirm('Stop your auto-refill? This removes the schedule.'))return;
  api('api/subscription.php?action=delete',{}).then(function(){sub=null;renderNow();$('#rfTitle').textContent='Set up auto-refill';toast('Auto-refill stopped.')}).catch(function(e){toast(e.message)});
 };
}
function loadSub(){
 api('api/subscription.php?action=get').then(function(d){sub=d.subscription;renderNow();fillForm()})
 .catch(function(e){var n=$('#rfNow');if(n)n.innerHTML='<p class="err">'+esc(e.message)+'</p>'});
}
function save(e){
 e.preventDefault();
 var err=$('#rfErr'),days=[];
 document.querySelectorAll('#rfDays input:checked').forEach(function(c){days.push(c.value)});
 if(!days.length){err.textContent='Pick at least one delivery day.';return}
 if(!Object.keys(cart).some(function(k){return cart[k]>0})){err.textContent='Add at least one item for each delivery.';return}
 if($('#rfAddr').value.trim().length<8){err.textContent='Enter a complete delivery address.';return}
 err.textContent='';
 var btn=e.target.querySelector('button[type=submit]');btn.disabled=true;
 api('api/subscription.php?action=save',{days:days,cart:cart,slot:$('#rfSlot').value,pay:$('#rfPay').value,address:$('#rfAddr').value.trim()})
 .then(function(d){sub=d.subscription;renderNow();fillForm();toast('Auto-refill saved. First delivery: '+(sub.next_delivery||'tomorrow'))})
 .catch(function(x){err.textContent=x.message}).then(function(){btn.disabled=false});
}

/* ---------- react to login / logout ---------- */
function refresh(){
 var u=window.__authUser||null,k=JSON.stringify(u);
 if(k===userKey&&sec.innerHTML)return;
 userKey=k;user=u;sub=null;
 loadReorder();
 if(!user){renderSection();return}
 api('api/products.php').then(function(d){P=d.products;renderSection()}).catch(function(){renderSection()});
}
document.addEventListener('authchange',refresh);
refresh();
})();
