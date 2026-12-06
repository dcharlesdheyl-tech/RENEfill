(function(){
var P=[],cart={},cur=null,poll=null;
var $=function(i){return document.getElementById(i)};
var peso=function(n){return '₱'+Number(n).toLocaleString('en-PH')};
var API='api/';
var STEPS=[['Received','Order received','The station has your order.'],['Preparing','Preparing','Gallons are being refilled and sealed.'],['Out for delivery','Out for delivery','A rider is on the way.'],['Delivered','Delivered','Enjoy your water.']];

function toast(m){var t=$('toast');t.textContent=m;t.classList.add('show');clearTimeout(t._t);t._t=setTimeout(function(){t.classList.remove('show')},3200)}
function lvl(n){$('count').textContent=n;$('level').style.setProperty('--lv',Math.min(100,18+n*4)+'%')}
function getJSON(url,opt){return fetch(url,opt).then(function(r){return r.text().then(function(t){
 var j;try{j=JSON.parse(t)}catch(e){throw new Error('Server reply was not JSON ('+r.status+' at '+location.host+'). Reply starts with: '+t.replace(/\s+/g,' ').slice(0,140))}
 if(!r.ok)throw new Error(j.error||'Request failed');return j})})}

function loadProducts(){
 getJSON(API+'products.php').then(function(d){
  P=d.products;lvl(d.gallons_today);
  var list=$('items');list.innerHTML='';
  P.forEach(function(x){
   var el=document.createElement('div');el.className='item';
   el.innerHTML='<div class="info"><b>'+x.name+'</b><span>'+x.d+'</span></div><div class="price">'+peso(x.p)+'</div><div class="qty"><button type="button" aria-label="Remove one '+x.name+'">−</button><output id="q-'+x.id+'">0</output><button type="button" aria-label="Add one '+x.name+'">+</button></div>';
   var b=el.querySelectorAll('button');
   b[0].onclick=function(){set(x.id,-1)};b[1].onclick=function(){set(x.id,1)};
   list.appendChild(el);
  });
  calc();
 }).catch(function(e){$('items').innerHTML='<p class="err">'+e.message+'</p>'});
}
function set(id,d){cart[id]=Math.max(0,Math.min(50,(cart[id]||0)+d));$('q-'+id).textContent=cart[id];calc()}
function calc(){
 var s=0,g=0;P.forEach(function(x){var q=cart[x.id]||0;s+=q*x.p;if(+x.g)g+=q});
 var any=s>0,fee=any&&g<5?20:0;
 $('sub').textContent=peso(s);$('fee').textContent=fee?peso(fee):(any?'Free':'₱0');$('tot').textContent=peso(s+fee);
 return {s:s,g:g,total:s+fee};
}

function show(o){
 var ol=$('steps');ol.innerHTML='';
 if(!o){$('smsg').textContent='No order selected yet. Place an order or enter an order number.';return}
 var st=STEPS.findIndex(function(s){return s[0]===o.status});
 $('smsg').textContent=st>=3?'Order '+o.order_no+' was delivered.':'Order '+o.order_no+' · '+STEPS[st][1];
 STEPS.forEach(function(s,i){
  var li=document.createElement('li');
  li.className=(i<st||(st===3&&i===3))?'done':(i===st?'now':'');
  li.innerHTML=s[1]+(i<=st?'<small>'+s[2]+'</small>':'');
  ol.appendChild(li);
 });
}
function track(no,quiet){
 return getJSON(API+'track_order.php?order_no='+encodeURIComponent(no)).then(function(o){
  $('terr').textContent='';cur=o.order_no;show(o);
  clearInterval(poll);
  if(o.status!=='Delivered')poll=setInterval(function(){track(cur,true)},5000);
 }).catch(function(e){if(!quiet)$('terr').textContent=e.message});
}

$('form').addEventListener('submit',function(e){
 e.preventDefault();
 var c=calc(),n=$('name').value.trim(),p=$('phone').value.replace(/\D/g,''),a=$('addr').value.trim(),err=$('err');
 if(!c.s){err.textContent='Add at least one item to your order.';return}
 if(!n){err.textContent='Enter your full name.';$('name').focus();return}
 if(p.length<10||p.length>12){err.textContent='Enter a valid mobile number, for example 09171234567.';$('phone').focus();return}
 if(a.length<8){err.textContent='Enter a complete delivery address.';$('addr').focus();return}
 err.textContent='';
 var btn=e.target.querySelector('button[type=submit]');btn.disabled=true;
 getJSON(API+'place_order.php',{method:'POST',headers:{'Content-Type':'application/json'},
  body:JSON.stringify({name:n,phone:p,addr:a,slot:$('slot').value,pay:$('pay').value,cart:cart})
 }).then(function(r){
  toast('Order '+r.order_no+' placed. Total '+peso(r.total));
  $('oid').value=r.order_no;track(r.order_no);
  cart={};P.forEach(function(x){$('q-'+x.id).textContent=0});calc();
  loadProducts();
  $('track').scrollIntoView({behavior:'smooth'});
 }).catch(function(x){err.textContent=x.message}).then(function(){btn.disabled=false});
});
$('tform').addEventListener('submit',function(e){
 e.preventDefault();
 var id=$('oid').value.trim();
 if(!id){$('terr').textContent='Enter your order number.';return}
 track(id);
});
loadProducts();show(null);
})();

// Load the customer login/register menu (auth.js) if index.html does not already include it.
if(!document.querySelector('script[src$="auth.js"]')){
 var a=document.createElement('script');a.src='auth.js';document.body.appendChild(a);
}
