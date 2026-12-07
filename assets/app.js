let csrfToken='';
const $=id=>document.getElementById(id);
const escapeHtml=value=>String(value??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const money=(minor,currency='ZAR')=>new Intl.NumberFormat('en-ZA',{style:'currency',currency}).format((Number(minor)||0)/100);
async function api(url,options={}){const headers={'Content-Type':'application/json',...(options.headers||{})};if(options.method&&options.method!=='GET')headers['X-CSRF-Token']=csrfToken;const response=await fetch(url,{...options,headers,credentials:'same-origin'});const data=await response.json().catch(()=>({error:'The server returned an invalid response.'}));if(!response.ok)throw new Error(data.error||'Request failed');return data;}
function openModal(item=null){const form=$('itemForm');form.reset();$('itemId').value=item?.id||'';$('photoManager').hidden=false;$('qrManager').hidden=!item;$('itemDocumentManager').hidden=!item;$('photoGallery').innerHTML='';$('photoFiles').value='';$('documentFile').value='';$('itemDocumentList').innerHTML='';$('modalTitle').textContent=item?'Edit item':'Add an item';$('saveItemButton').textContent=item?'Save changes':'Save item';if(item){for(const [key,value] of Object.entries(item)){if(form.elements[key])form.elements[key].value=value??'';}form.elements.purchase_price.value=item.purchase_price_minor===null?'':(Number(item.purchase_price_minor)/100).toFixed(2);form.elements.estimated_value.value=item.estimated_value_minor===null?'':(Number(item.estimated_value_minor)/100).toFixed(2);} if(item){loadPhotos(item.id).catch(error=>$('formMessage').textContent=error.message);loadItemDocuments(item.id).catch(error=>$('itemDocumentList').textContent=error.message);renderQrLabel(item);}$('formMessage').textContent='';$('itemModal').hidden=false;form.elements.name.focus(); }
function closeModal(){ $('itemModal').hidden=true;$('itemForm').reset();$('formMessage').textContent=''; }
let organisation={categories:[],folders:[],locations:[]};
function treeOptions(items,emptyLabel){return '<option value="">'+emptyLabel+'</option>'+items.map(x=>'<option value="'+x.id+'">'+'　'.repeat(Number(x.depth||0))+escapeHtml(x.name)+'</option>').join('');}
function renderOrganisationTree(kind){const items=organisation[kind];const target=$(kind==='categories'?'categoryTree':kind==='folders'?'folderTree':'locationTree');target.innerHTML=items.map(x=>'<div class="organisation-node" data-node-id="'+x.id+'" data-kind="'+kind+'" style="--depth:'+Math.min(Number(x.depth||0),8)+'"><span class="tree-branch">'+(Number(x.depth||0)?'↳':'•')+'</span><span class="organisation-node-name">'+escapeHtml(x.name)+'</span><span class="organisation-node-actions"><button type="button" class="node-edit" data-id="'+x.id+'" data-kind="'+kind+'" aria-label="Edit '+escapeHtml(x.name)+'">Edit</button><button type="button" class="node-delete" data-id="'+x.id+'" data-kind="'+kind+'" aria-label="Delete '+escapeHtml(x.name)+'">×</button></span></div>').join('')||'<small class="muted">Nothing added yet.</small>';const parentOptions=treeOptions(items,'Top-level '+(kind==='categories'?'category':kind==='folders'?'folder':'location'));document.querySelectorAll('.organisation-form[data-kind="'+kind+'"] select[name="parent_id"]').forEach(select=>{const previous=select.value;select.innerHTML=parentOptions;if(items.some(x=>String(x.id)===previous))select.value=previous;});}
function beginOrganisationEdit(kind,id){const node=document.querySelector('.organisation-node[data-kind="'+kind+'"][data-node-id="'+id+'"]');const item=organisation[kind].find(x=>String(x.id)===String(id));if(!node||!item)return;const choices=organisation[kind].filter(x=>String(x.id)!==String(id)&&!x.path.startsWith(item.path+' / '));node.innerHTML='<form class="organisation-edit-form" data-kind="'+kind+'" data-id="'+id+'"><input name="name" maxlength="100" required aria-label="Entry name" value="'+escapeHtml(item.name)+'"><select name="parent_id" aria-label="Move under"><option value="">Top level</option>'+choices.map(x=>'<option value="'+x.id+'" '+(String(x.id)===String(item.parent_id||'')?'selected':'')+'>'+'　'.repeat(Number(x.depth||0))+escapeHtml(x.name)+'</option>').join('')+'</select><button type="submit" class="node-save">Save</button><button type="button" class="node-cancel">Cancel</button></form>';}
async function saveOrganisationEdit(form){const kind=form.dataset.kind,id=form.dataset.id;const fields=new FormData(form);await api('/api/organise.php?kind='+kind,{method:'PATCH',body:JSON.stringify({id,name:String(fields.get('name')||'').trim(),parent_id:fields.get('parent_id')||null})});await loadOrganisation();}
async function loadOrganisation(){
 const kinds=['categories','folders','locations'];
 const results=await Promise.all(kinds.map(async kind=>{
  const data=await api('/api/organise.php?kind='+encodeURIComponent(kind));
  if(!Array.isArray(data.items))throw new Error('The '+kind+' list returned an invalid response.');
  return [kind,data.items];
 }));
 for(const [kind,items] of results)organisation[kind]=items;
 for(const kind of kinds)renderOrganisationTree(kind);
 const selectors=[
  ['categorySelect','categories','Uncategorised'],
  ['folderSelect','folders','No folder'],
  ['locationSelect','locations','Not specified']
 ];
 for(const [id,kind,label] of selectors){
  const select=$(id);
  if(!select)continue;
  const previous=select.value;
  select.innerHTML=treeOptions(organisation[kind],label);
  if(organisation[kind].some(item=>String(item.id)===previous))select.value=previous;
 }
}
function renderItems(items){const list=$('inventoryList');$('itemCount').textContent=items.length+' item'+(items.length===1?'':'s');if(!items.length){list.innerHTML='<div class="empty-state"><span>▤</span><strong>No matching possessions</strong><p>Try another search or add a new item.</p><button class="primary-button" id="emptyAddButton">＋ Add an item</button></div>';return;}
list.innerHTML=items.map(item=>'<article class="item-row" data-edit-id="'+item.id+'"><div class="item-thumb">▤</div><div class="item-main"><strong>'+escapeHtml(item.name)+'</strong><small>'+escapeHtml([item.brand,item.model].filter(Boolean).join(' · ')||item.description||'Personal possession')+'</small><div class="item-meta"><span>'+escapeHtml(item.category_name||'Uncategorised')+'</span><span>⌖ '+escapeHtml(item.location_name||'No location')+'</span>'+(item.folder_name?'<span>▣ '+escapeHtml(item.folder_name)+'</span>':'')+'<span>Qty '+escapeHtml(item.quantity)+'</span></div></div><div class="item-value">'+(item.estimated_value_minor!==null?money(item.estimated_value_minor,item.value_currency||'ZAR'):'<span class="muted">No value</span>')+'<small>ESTIMATED VALUE</small></div><button class="icon-button edit-item" data-id="'+item.id+'" aria-label="Edit '+escapeHtml(item.name)+'" title="Edit item">✎</button><button class="icon-button archive-item" data-id="'+item.id+'" aria-label="Archive '+escapeHtml(item.name)+'" title="Archive item">⋯</button></article>').join('');}
let allItems=[];
async function loadInventory(){const data=await api('/api/items.php');allItems=data.items;renderItems(allItems);const s=data.summary||{};$('statItems').textContent=Number(s.item_count||0).toLocaleString('en-ZA');const totals=s.value_totals||[];$('statValue').textContent=totals.length===0?money(0):totals.length===1?money(totals[0].total_minor,totals[0].currency||'ZAR'):'Multiple currencies';await loadSummary();}
function renderQrLabel(item){const target=$('itemQrCode');target.innerHTML='';$('qrItemName').textContent=item.name||'Inventory item';if(!item.uuid||typeof QRCode==='undefined')return;const itemUrl=new URL('/',location.origin);itemUrl.searchParams.set('item',item.uuid);new QRCode(target,{text:itemUrl.toString(),width:144,height:144,colorDark:'#102238',colorLight:'#ffffff',correctLevel:QRCode.CorrectLevel.M});}
async function loadPhotos(itemId){const data=await api('/api/photos.php?item_id='+encodeURIComponent(itemId));$('photoGallery').innerHTML=data.photos.map(photo=>'<div class="photo-tile"><img src="'+photo.url+'" alt="'+escapeHtml(photo.caption||'Item photograph')+'"><button type="button" class="photo-remove" data-photo-id="'+photo.id+'" aria-label="Remove photograph">×</button></div>').join('')||'<small class="muted">No photographs added yet.</small>'; }
function formatFileSize(bytes){const n=Number(bytes)||0;return n<1024?n+' B':n<1048576?(n/1024).toFixed(1)+' KB':(n/1048576).toFixed(1)+' MB';}
function documentRows(documents,includeItem=false){if(!documents.length)return '<small class="muted">No documents attached yet.</small>';return documents.map(doc=>'<div class="document-row"><div class="document-file-icon">▤</div><div class="document-file-main"><strong>'+escapeHtml(doc.original_name)+'</strong><small>'+escapeHtml(String(doc.document_type||'other').toUpperCase())+(includeItem?' · '+escapeHtml(doc.item_name||''):'')+' · '+formatFileSize(doc.file_size)+'</small></div><a class="document-open" href="/api/documents.php?document='+encodeURIComponent(doc.id)+'" target="_blank" rel="noopener">Open</a><button type="button" class="document-delete" data-document-id="'+doc.id+'" data-item-id="'+doc.item_id+'" aria-label="Delete '+escapeHtml(doc.original_name)+'">×</button></div>').join('');}
async function loadItemDocuments(itemId){const data=await api('/api/documents.php?item_id='+encodeURIComponent(itemId));$('itemDocumentList').innerHTML=documentRows(data.documents);}
async function loadDocumentLibrary(){const data=await api('/api/documents.php');$('documentLibraryList').innerHTML=documentRows(data.documents,true);}
async function uploadSelectedDocument(){const itemId=$('itemId').value,file=$('documentFile').files?.[0];if(!itemId||!file)return;const form=new FormData();form.append('document',file);form.append('document_type',$('documentTypeSelect').value);const response=await fetch('/api/documents.php?item_id='+encodeURIComponent(itemId),{method:'POST',body:form,credentials:'same-origin',headers:{'X-CSRF-Token':csrfToken}});const data=await response.json().catch(()=>({error:'Document upload failed.'}));if(!response.ok)throw new Error(data.error||'Document upload failed.');$('documentFile').value='';await Promise.all([loadItemDocuments(itemId),loadDocumentLibrary(),loadSummary()]);}
async function removeDocument(itemId,documentId){if(!confirm('Delete this attached document? This removes the stored file.'))return;await api('/api/documents.php?item_id='+encodeURIComponent(itemId)+'&id='+encodeURIComponent(documentId),{method:'DELETE'});await Promise.all([loadItemDocuments(itemId),loadDocumentLibrary(),loadSummary()]);}
async function uploadSelectedPhotos(){const itemId=$('itemId').value;const files=Array.from($('photoFiles').files||[]);if(!itemId||!files.length)return;for(const file of files){const form=new FormData();form.append('photo',file);const response=await fetch('/api/photos.php?item_id='+encodeURIComponent(itemId),{method:'POST',body:form,credentials:'same-origin',headers:{'X-CSRF-Token':csrfToken}});const data=await response.json().catch(()=>({error:'Upload failed.'}));if(!response.ok)throw new Error(data.error||'Photo upload failed.');} $('photoFiles').value='';await loadPhotos(itemId);await loadSummary();}
let reportData=null;
function reportCurrency(minor,currency){try{return new Intl.NumberFormat('en-ZA',{style:'currency',currency}).format((Number(minor)||0)/100);}catch{return ((Number(minor)||0)/100).toFixed(2)+' '+currency;}}
function reportDateTime(value){const date=new Date(value);return Number.isNaN(date.getTime())?value:date.toLocaleString('en-ZA');}
function renderReportTable(rows,kind){
 if(!rows.length)return '<p class="muted report-empty">No records yet.</p>';
 return '<div class="report-table">'+rows.map(row=>'<div class="report-table-row"><span>'+escapeHtml(row.label)+'</span><strong>'+Number(row.item_count||0).toLocaleString('en-ZA')+' items</strong>'+' '+'</div>').join('')+'</div>';
}
function renderReports(data){
 reportData=data;const s=data.summary||{};
 const stats=[['ITEM RECORDS',Number(s.item_count||0).toLocaleString('en-ZA')],['TOTAL QUANTITY',Number(s.total_quantity||0).toLocaleString('en-ZA')],['WARRANTY COVERED',Number(s.covered_items||0).toLocaleString('en-ZA')],['EXPIRED WARRANTIES',Number(s.expired_warranties||0).toLocaleString('en-ZA')]];
 $('reportSummary').innerHTML=stats.map((stat,i)=>'<div class="report-stat"><span>'+stat[0]+'</span><strong class="'+(i===3&&Number(s.expired_warranties)>0?'alert':'')+'">'+stat[1]+'</strong></div>').join('');
 const currencyList=rows=>rows.length?rows.map(row=>'<div class="report-currency-row"><span>'+escapeHtml(row.currency)+'</span><strong>'+escapeHtml(reportCurrency(row.total_minor,row.currency))+'</strong></div>').join(''):'<small class="muted">No values recorded.</small>';
 $('reportEstimatedValues').innerHTML=currencyList(data.values_by_currency||[]);
 $('reportPurchaseValues').innerHTML=currencyList(data.purchase_by_currency||[]);
 $('reportCategories').innerHTML=renderReportTable(data.by_category||[],'category');
 $('reportLocations').innerHTML=renderReportTable(data.by_location||[],'location');
 $('reportGeneratedAt').textContent='Generated '+reportDateTime(data.generated_at);
 const rows=data.items||[];
 $('insuranceReportContent').innerHTML='<div class="insurance-report-summary"><span><b>'+stats[0][1]+'</b> item records</span><span><b>'+stats[1][1]+'</b> total quantity</span><span><b>'+Number(s.covered_items||0)+'</b> warranty covered</span></div><div class="insurance-report-table-wrap"><table class="insurance-report-table"><thead><tr><th>Possession</th><th>Category / location</th><th>Condition</th><th>Qty</th><th>Estimated value</th><th>Warranty until</th><th>Records</th></tr></thead><tbody>'+rows.map(item=>'<tr><td><strong>'+escapeHtml(item.name)+'</strong><small>'+escapeHtml([item.brand,item.model].filter(Boolean).join(' · '))+'</small><small>Serial: '+escapeHtml(item.serial_number||'—')+'</small></td><td>'+escapeHtml(item.category_name||'Uncategorised')+'<small>'+escapeHtml(item.location_name||'No location')+'</small></td><td>'+escapeHtml(item.condition_label||'—')+'</td><td>'+escapeHtml(item.quantity)+'</td><td>'+(item.estimated_value_minor===null?'—':escapeHtml(reportCurrency(item.estimated_value_minor,item.value_currency)))+'</td><td>'+escapeHtml(item.warranty_until||'—')+'</td><td>'+Number(item.document_count||0)+' docs / '+Number(item.photo_count||0)+' photos</td></tr>').join('')+'</tbody></table></div>';
}
async function loadReports(){const data=await api('/api/reports.php');renderReports(data);}
let valuationRecords=[];
function valuationMoney(minor,currency='ZAR'){try{return new Intl.NumberFormat('en-ZA',{style:'currency',currency}).format((Number(minor)||0)/100);}catch{return (Number(minor||0)/100).toFixed(2)+' '+currency;}}
function valuationDate(value){if(!value)return '—';const parts=String(value).split('-');return parts.length===3?parts[2]+'/'+parts[1]+'/'+parts[0]:value;}
function renderValuations(items=[]){
 const select=$('valuationItem'),previous=select.value;
 select.innerHTML='<option value="">Choose an item</option>'+items.map(item=>'<option value="'+item.id+'">'+escapeHtml(item.name)+(item.brand?' · '+escapeHtml(item.brand):'')+'</option>').join('');
 if(items.some(item=>String(item.id)===previous))select.value=previous;
 $('valuationCount').textContent=valuationRecords.length+' record'+(valuationRecords.length===1?'':'s');
 $('valuationHistory').innerHTML=valuationRecords.map((record,index)=>{
  const older=valuationRecords.slice(index+1).find(entry=>String(entry.item_id)===String(record.item_id)&&entry.currency===record.currency);
  let change='';
  if(older){const delta=Number(record.value_minor)-Number(older.value_minor);const pct=Number(older.value_minor)>0?(delta/Number(older.value_minor))*100:null;change='<span class="valuation-change '+(delta>0?'up':delta<0?'down':'same')+'">'+(delta>0?'+':'')+valuationMoney(delta,record.currency)+(pct===null?'':' ('+(pct>0?'+':'')+pct.toFixed(1)+'%)')+' since previous</span>';}
  return '<article class="valuation-row"><div class="valuation-icon">◇</div><div class="valuation-main"><strong>'+escapeHtml(record.item_name)+'</strong><small>'+escapeHtml([record.brand,record.model].filter(Boolean).join(' · ')||'Personal possession')+'</small><div class="valuation-meta"><span>'+escapeHtml(valuationDate(record.valuation_date))+'</span>'+(record.notes?'<span>'+escapeHtml(record.notes)+'</span>':'')+'</div></div><div class="valuation-amount"><strong>'+escapeHtml(valuationMoney(record.value_minor,record.currency))+'</strong>'+change+'</div></article>';
 }).join('')||'<div class="warranty-empty"><strong>No valuation history yet</strong><p>Record an estimate above or update an item&#39;s estimated value.</p></div>';
}
async function loadValuations(){
 const data=await api('/api/valuations.php');valuationRecords=data.valuations||[];renderValuations(data.items||[]);
}
let warrantyRecords=[];
let warrantyFilter='all';
function warrantyDate(value){if(!value)return '—';const parts=String(value).split('-');return parts.length===3?parts[2]+'/'+parts[1]+'/'+parts[0]:value;}
function renderWarranties(){
 const filtered=warrantyFilter==='all'?warrantyRecords:warrantyRecords.filter(item=>item.warranty_status===warrantyFilter);
 $('warrantyList').innerHTML=filtered.map(item=>{
  const status=item.warranty_status;
  const detail=status==='expired'?'Expired '+Math.abs(Number(item.days_remaining))+' day'+(Math.abs(Number(item.days_remaining))===1?'':'s')+' ago':status==='expiring'?(Number(item.days_remaining)===0?'Expires today':'Expires in '+item.days_remaining+' day'+(Number(item.days_remaining)===1?'':'s')):' '+item.days_remaining+' days remaining';
  return '<article class="warranty-row"><div class="warranty-icon">'+(status==='expired'?'!':status==='expiring'?'◷':'✓')+'</div><div class="warranty-main"><strong>'+escapeHtml(item.name)+'</strong><small>'+escapeHtml([item.brand,item.model].filter(Boolean).join(' · ')||'Personal possession')+'</small><div class="warranty-meta"><span>Warranty until '+escapeHtml(warrantyDate(item.warranty_until))+'</span><span>⌖ '+escapeHtml(item.location_name||'No location')+'</span></div></div><div class="warranty-state '+status+'"><strong>'+escapeHtml(detail.trim())+'</strong><small>'+status.toUpperCase()+'</small></div><button type="button" class="icon-button warranty-edit" data-id="'+item.id+'" aria-label="Edit '+escapeHtml(item.name)+'" title="Edit warranty details">✎</button></article>';
 }).join('')||'<div class="warranty-empty"><strong>No '+(warrantyFilter==='all'?'warranties recorded':warrantyFilter+' warranties')+'</strong><p>Add a warranty end date to an item to track its cover here.</p></div>';
 document.querySelectorAll('[data-warranty-filter]').forEach(button=>button.classList.toggle('active',button.dataset.warrantyFilter===warrantyFilter));
}
let serviceRecords=[];
function serviceDate(value){if(!value)return '—';const parts=String(value).split('-');return parts.length===3?parts[2]+'/'+parts[1]+'/'+parts[0]:value;}
function serviceCost(record){if(record.cost_minor===null||record.cost_minor===undefined)return 'Cost not recorded';try{return new Intl.NumberFormat('en-ZA',{style:'currency',currency:record.currency||'ZAR'}).format(Number(record.cost_minor)/100);}catch{return (Number(record.cost_minor)/100).toFixed(2)+' '+record.currency;}}
function renderServiceRecords(items=[]){
 const selector=$('serviceItem'),previous=selector.value;
 selector.innerHTML='<option value="">Choose an item</option>'+items.map(item=>'<option value="'+item.id+'">'+escapeHtml(item.name)+((item.brand||item.model)?' · '+escapeHtml([item.brand,item.model].filter(Boolean).join(' ')):'')+'</option>').join('');
 if(items.some(item=>String(item.id)===previous))selector.value=previous;
 $('serviceHistory').innerHTML=serviceRecords.map(record=>{
  const days=record.days_to_due===null?null:Number(record.days_to_due);
  const due=days===null?'':days<0?'<span class="service-due overdue">Overdue '+Math.abs(days)+' day'+(Math.abs(days)===1?'':'s')+'</span>':days===0?'<span class="service-due soon">Due today</span>':days<=30?'<span class="service-due soon">Due in '+days+' days</span>':'<span class="service-due">Next due '+escapeHtml(serviceDate(record.next_due_date))+'</span>';
  return '<article class="service-row"><div class="service-icon">'+(record.service_type==='repair'?'⚒':record.service_type==='inspection'?'⌕':'↻')+'</div><div class="service-main"><strong>'+escapeHtml(record.item_name)+'</strong><small>'+escapeHtml([record.brand,record.model].filter(Boolean).join(' · ')||'Personal possession')+'</small><div class="service-meta"><span>'+escapeHtml(record.service_type.replace('_',' ').toUpperCase())+'</span><span>'+escapeHtml(serviceDate(record.service_date))+'</span>'+(record.provider?'<span>'+escapeHtml(record.provider)+'</span>':'')+'</div>'+(record.notes?'<p>'+escapeHtml(record.notes)+'</p>':'')+'</div><div class="service-cost"><strong>'+escapeHtml(serviceCost(record))+'</strong>'+due+'</div></article>';
 }).join('')||'<div class="warranty-empty"><strong>No service history yet</strong><p>Record the first repair, inspection or routine service for one of your possessions.</p></div>';
}
async function loadServiceRecords(){
 const data=await api('/api/service-records.php');serviceRecords=data.records||[];renderServiceRecords(data.items||[]);
 $('serviceRecordCount').textContent=Number(data.summary?.records||0).toLocaleString('en-ZA');
 $('serviceUpcomingCount').textContent=Number(data.summary?.upcoming||0).toLocaleString('en-ZA');
 $('serviceOverdueCount').textContent=Number(data.summary?.overdue||0).toLocaleString('en-ZA');
}
async function loadWarranties(){
 const data=await api('/api/warranties.php');warrantyRecords=data.warranties||[];
 $('warrantyActive').textContent=Number(data.summary?.active||0).toLocaleString('en-ZA');
 $('warrantyExpiring').textContent=Number(data.summary?.expiring||0).toLocaleString('en-ZA');
 $('warrantyExpired').textContent=Number(data.summary?.expired||0).toLocaleString('en-ZA');
 renderWarranties();
}
async function loadSummary(){const {summary}=await api('/api/summary.php');$('statLocations').textContent=summary.locations;$('statDocs').textContent=(summary.documents+summary.photos).toLocaleString('en-ZA');$('statMediaHint').textContent=summary.documents+' documents · '+summary.photos+' photos';}
async function checkForUpdates(){try{const data=await api('/api/update.php');$('appVersion').textContent='VERSION '+(data.installed_version||'—');if(!data.update_available)return;$('updateTitle').textContent='Inventory-IQ '+data.latest_version+' is available';$('updateDescription').textContent='You are running version '+data.installed_version+'. Install the latest release to update your application.';$('updateReleaseLink').href=data.release_url||'https://github.com/Double-IQ/Inventory-IQ/releases';$('updateNotice').hidden=false;}catch(error){console.warn('Update check unavailable:',error.message);}}
async function initialise(){try{const auth=await api('/api/auth.php');csrfToken=auth.csrf;if(!auth.configured){location.href='/setup.php';return;}if(!auth.authenticated){location.href='/login.php';return;}if(auth.user?.name)$('accountLabel').textContent=auth.user.name.toUpperCase();await Promise.all([checkForUpdates(),loadOrganisation(),loadInventory(),loadDocumentLibrary(),loadWarranties(),loadServiceRecords(),loadValuations(),loadReports()]);const requestedItem=new URLSearchParams(location.search).get('item');if(requestedItem){const match=allItems.find(item=>item.uuid===requestedItem);if(match)openModal(match);}}catch(error){if(error.message.includes('sign in'))location.href='/login.php';else console.error(error);}}
$('menuToggle')?.addEventListener('click',()=>$('sidebar').classList.toggle('open'));
$('addItemButton')?.addEventListener('click',openModal);$('inventoryList')?.addEventListener('click',e=>{if(e.target.closest('#emptyAddButton'))openModal();});
$('closeModal')?.addEventListener('click',closeModal);$('cancelModal')?.addEventListener('click',closeModal);
$('itemModal')?.addEventListener('click',e=>{if(e.target===$('itemModal'))closeModal();});
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!$('itemModal').hidden)closeModal();});
$('itemForm')?.addEventListener('submit',async e=>{e.preventDefault();const button=$('saveItemButton'),message=$('formMessage');button.disabled=true;message.textContent='Saving item…';const raw=Object.fromEntries(new FormData(e.currentTarget));const editId=raw.id;delete raw.id;for(const key of ['category_id','location_id','folder_id'])if(raw[key]==='')raw[key]=null;for(const key of ['purchase_price','estimated_value'])if(raw[key]==='')raw[key]=null;raw.quantity=Number(raw.quantity||1);try{const saved=await api(editId?('/api/items.php?id='+encodeURIComponent(editId)):'/api/items.php',{method:editId?'PATCH':'POST',body:JSON.stringify(raw)});const itemId=editId||saved.id;if($('photoFiles').files.length){$('itemId').value=itemId;await uploadSelectedPhotos();}closeModal();await Promise.all([loadInventory(),loadWarranties(),loadServiceRecords(),loadValuations(),loadReports()]);}catch(error){message.textContent=error.message;}finally{button.disabled=false;}});
$('searchItems')?.addEventListener('input',e=>{const q=e.target.value.toLowerCase().trim();renderItems(allItems.filter(x=>[x.name,x.brand,x.model,x.serial_number,x.barcode,x.category_name,x.location_name].some(v=>String(v||'').toLowerCase().includes(q))));});
$('refreshButton')?.addEventListener('click',()=>loadInventory().catch(e=>alert(e.message)));
document.querySelectorAll('.organisation-tree').forEach(tree=>{tree.addEventListener('click',async event=>{const edit=event.target.closest('.node-edit');if(edit){beginOrganisationEdit(edit.dataset.kind,edit.dataset.id);return;}if(event.target.closest('.node-cancel')){await loadOrganisation();return;}const del=event.target.closest('.node-delete');if(del){const kind=del.dataset.kind,id=del.dataset.id;if(!confirm('Delete this organisation entry? It will only be deleted if it has no child entries or assigned items.'))return;try{await api('/api/organise.php?kind='+kind,{method:'DELETE',body:JSON.stringify({id})});await loadOrganisation();}catch(error){alert(error.message);}}});tree.addEventListener('submit',async event=>{const form=event.target.closest('.organisation-edit-form');if(!form)return;event.preventDefault();const button=form.querySelector('.node-save');button.disabled=true;try{await saveOrganisationEdit(form);}catch(error){alert(error.message);button.disabled=false;}});});
document.querySelectorAll('.organisation-form').forEach(form=>form.addEventListener('submit',async event=>{event.preventDefault();const kind=form.dataset.kind;const fields=new FormData(form);const name=String(fields.get('name')||'').trim();if(!name)return;const parentId=fields.get('parent_id')||null;const button=form.querySelector('button[type="submit"]');button.disabled=true;try{await api('/api/organise.php?kind='+kind,{method:'POST',body:JSON.stringify({name,parent_id:parentId})});form.elements.name.value='';form.elements.parent_id.value='';await loadOrganisation();}catch(error){alert(error.message);}finally{button.disabled=false;}}));
$('inventoryList')?.addEventListener('click',async e=>{const edit=e.target.closest('.edit-item');if(edit){const item=allItems.find(x=>String(x.id)===edit.dataset.id);if(item)openModal(item);return;}const button=e.target.closest('.archive-item');if(!button)return;const item=allItems.find(x=>String(x.id)===button.dataset.id);if(!item||!confirm('Archive "'+item.name+'"? It will be removed from the active inventory.'))return;try{await api('/api/items.php?id='+encodeURIComponent(button.dataset.id),{method:'DELETE'});await Promise.all([loadInventory(),loadWarranties(),loadServiceRecords(),loadReports()]);}catch(error){alert(error.message);}});
$('logoutButton')?.addEventListener('click',async()=>{try{await api('/api/auth.php',{method:'POST',body:JSON.stringify({action:'logout'})});location.href='/login.php';}catch(error){alert(error.message);}});
if('serviceWorker'in navigator&&location.protocol.startsWith('http'))window.addEventListener('load',()=>navigator.serviceWorker.register('/sw.js').catch(()=>{}));
initialise();

$('photoFiles')?.addEventListener('change',async()=>{try{await uploadSelectedPhotos();}catch(error){$('formMessage').textContent=error.message;}});
$('photoGallery')?.addEventListener('click',async e=>{const button=e.target.closest('.photo-remove');if(!button)return;const itemId=$('itemId').value;if(!itemId)return;if(!confirm('Remove this photograph from the item?'))return;try{await api('/api/photos.php?item_id='+encodeURIComponent(itemId)+'&id='+encodeURIComponent(button.dataset.photoId),{method:'DELETE'});await loadPhotos(itemId);await loadSummary();}catch(error){$('formMessage').textContent=error.message;}});

$('printQrButton')?.addEventListener('click',()=>{window.print();});

$('documentFile')?.addEventListener('change',async()=>{try{await uploadSelectedDocument();}catch(error){$('formMessage').textContent=error.message;$('documentFile').value='';}});
$('itemDocumentList')?.addEventListener('click',async event=>{const button=event.target.closest('.document-delete');if(!button)return;try{await removeDocument(button.dataset.itemId,button.dataset.documentId);}catch(error){$('formMessage').textContent=error.message;}});
$('documentLibraryList')?.addEventListener('click',async event=>{const button=event.target.closest('.document-delete');if(!button)return;try{await removeDocument(button.dataset.itemId,button.dataset.documentId);}catch(error){alert(error.message);}});
$('refreshDocumentsButton')?.addEventListener('click',()=>loadDocumentLibrary().catch(error=>alert(error.message)));

$('refreshWarrantiesButton')?.addEventListener('click',()=>loadWarranties().catch(error=>alert(error.message)));
$('warrantyList')?.addEventListener('click',event=>{const button=event.target.closest('.warranty-edit');if(!button)return;const item=warrantyRecords.find(record=>String(record.id)===button.dataset.id);if(item)openModal(item);});
document.querySelectorAll('[data-warranty-filter]').forEach(button=>button.addEventListener('click',()=>{warrantyFilter=button.dataset.warrantyFilter;renderWarranties();}));

$('refreshValuationsButton')?.addEventListener('click',()=>loadValuations().catch(error=>alert(error.message)));
$('valuationForm')?.addEventListener('submit',async event=>{event.preventDefault();const form=event.currentTarget,button=$('saveValuationButton'),message=$('valuationMessage');button.disabled=true;message.textContent='Saving valuation…';const data=Object.fromEntries(new FormData(form));try{await api('/api/valuations.php',{method:'POST',body:JSON.stringify(data)});const selected=data.item_id;form.reset();form.elements.valuation_date.value=new Date().toISOString().slice(0,10);await Promise.all([loadInventory(),loadValuations(),loadReports()]);$('valuationItem').value=selected;message.textContent='Valuation recorded.';}catch(error){message.textContent=error.message;}finally{button.disabled=false;}});
$('valuationForm')?.elements.valuation_date && ($('valuationForm').elements.valuation_date.value=new Date().toISOString().slice(0,10));

$('refreshReportsButton')?.addEventListener('click',()=>loadReports().catch(error=>alert(error.message)));
$('printInsuranceReport')?.addEventListener('click',()=>{if(!reportData){alert('The report is not ready yet.');return;}document.body.classList.add('printing-insurance-report');window.print();document.body.classList.remove('printing-insurance-report');});


$('restoreBackupForm')?.addEventListener('submit',async event=>{
    event.preventDefault();
    const form=event.currentTarget,button=$('restoreBackupButton'),message=$('restoreBackupMessage');
    const file=$('restoreBackupFile').files[0];
    if(!file){message.textContent='Choose a backup archive first.';return;}
    if(!confirm('Restore this backup? This replaces the current inventory, categories, locations, valuations, photos and documents. Download a current backup first if you may need the existing data.'))return;
    button.disabled=true;message.textContent='Uploading and validating backup… Do not close this page.';
    try{
        const response=await fetch('/api/restore.php',{method:'POST',headers:{'X-CSRF-Token':csrfToken},body:new FormData(form),credentials:'same-origin'});
        const data=await response.json().catch(()=>({error:'The server returned an invalid response.'}));
        if(!response.ok)throw new Error(data.error||'Restore failed.');
        message.textContent=data.message||'Restore completed. Reloading…';
        setTimeout(()=>location.reload(),900);
    }catch(error){message.textContent=error.message;}
    finally{button.disabled=false;}
});

$('installUpdateButton')?.addEventListener('click',async()=>{const button=$('installUpdateButton'),message=$('updateMessage');if(!confirm('Install the latest Inventory-IQ release now? Your inventory database, photographs and documents are kept in private storage and are not replaced by application updates.'))return;button.disabled=true;message.textContent='Downloading and installing update… Please keep this page open.';try{const data=await api('/api/update.php',{method:'POST',body:JSON.stringify({action:'install'})});message.textContent=data.message||'Update installed. Reloading…';setTimeout(()=>location.reload(),1200);}catch(error){message.textContent=error.message;button.disabled=false;}});

$('refreshServiceButton')?.addEventListener('click',()=>loadServiceRecords().catch(error=>alert(error.message)));
$('serviceForm')?.addEventListener('submit',async event=>{event.preventDefault();const form=event.currentTarget,button=$('saveServiceButton'),message=$('serviceMessage');button.disabled=true;message.textContent='Saving service record…';const data=Object.fromEntries(new FormData(form));try{await api('/api/service-records.php',{method:'POST',body:JSON.stringify(data)});const selected=data.item_id;form.reset();form.elements.service_date.value=new Date().toISOString().slice(0,10);$('serviceItem').value=selected;await loadServiceRecords();message.textContent='Service record saved.';}catch(error){message.textContent=error.message;}finally{button.disabled=false;}});
$('serviceForm')?.elements.service_date && ($('serviceForm').elements.service_date.value=new Date().toISOString().slice(0,10));
