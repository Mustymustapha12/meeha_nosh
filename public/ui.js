const $=s=>document.querySelector(s)
$('#menu')?.addEventListener('click',()=>document.body.classList.toggle('open'))
$('#print')?.addEventListener('click',()=>window.print())
const trend=$('#trend')
if(trend){
 const series=JSON.parse(trend.dataset.values)
 new Chart(trend,{type:'bar',data:{labels:Object.keys(series).map(d=>d.slice(5)),datasets:['Revenue','Expenses','Profit'].map((label,i)=>({label,type:i===2?'line':'bar',borderRadius:6,tension:.25,borderColor:['#df3656','#e29a37','#168471'][i],backgroundColor:['#df3656','#e29a37','#168471'][i],data:Object.values(series).map(r=>r[i])}))},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{position:'bottom',labels:{usePointStyle:true,boxHeight:7}}}}})
}
const lines=$('.lines')
if(lines){
 const form=lines.closest('form'),input=k=>form.elements.namedItem(k)
 const fmt=n=>n.toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2})
 function update(){
 let subtotal=0
 for(const row of lines.querySelectorAll('.entry')){
 const get=k=>row.querySelector('[name="'+k+'[]"]')
 const d=get('stock').selectedOptions[0].dataset
 const unit=get('measure')?.value
 let qty=Number(get('units').value)
 if(unit&&unit!==d.unit)qty*=unit==='kg'||unit==='L'?1000:.001
 const price=input('tier')?.value==='Wholesale'&&Number(d.wholesale)?d.wholesale:d.price
 const value=get('value')?Number(get('value').value):input('tier')?qty*price/100:qty*d.worth*10/d.qty
 row.querySelector('output').textContent=Number.isFinite(value)?fmt(value):'—'
 subtotal+=Number.isFinite(value)?Math.round(value*100):0
 }
 const base=subtotal-Math.round((input('discount')?.value||0)*100)
 const total=(base+(input('tier')?Math.round(base*lines.dataset.tax/100):0)+Math.round((input('extra')?.value||0)*100))/100
 const pieces=input('qty')?.value||input('expected')?.value
 $('#estimate').textContent='Estimated total · '+fmt(total)+(Number(pieces)?'  /  '+fmt(total/pieces)+' each':'')+(input('paid')?'  ·  Balance '+fmt(total-input('paid').value):'')
 }
 form.addEventListener('input',e=>{
 if(e.target.name==='service')input('extra').value=e.target.value==='Delivery'?$('#delivery').dataset.fee:0
 if(e.target.name==='party'&&input('tier'))input('tier').value=e.target.selectedOptions[0].text.endsWith('Wholesale')?'Wholesale':'Retail'
 update()
 })
 lines.addEventListener('click',e=>{
 const row=$('.entry')
 if(e.target.id==='append'){const next=row.cloneNode(true);next.querySelectorAll('select').forEach(s=>s.selectedIndex=0);next.querySelectorAll('input').forEach(i=>i.value='');lines.insertBefore(next,e.target)}
 if(e.target.matches('.remove')&&lines.querySelectorAll('.entry').length>1)e.target.closest('.entry').remove()
 update()
 })
 update()
}
for(const form of document.querySelectorAll('form[method=post]'))form.addEventListener('submit',e=>{
 const action=form.elements.namedItem('action').value
 if(['Close','Status','Sale','Reverse','Production','Adjustment','Payment','Purchase'].includes(action)&&!confirm('Save this '+action.toLowerCase()+' and post any related stock or payment changes?')){e.preventDefault();return}
 if(e.submitter)e.submitter.disabled=true
})
