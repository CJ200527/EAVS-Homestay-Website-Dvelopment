/* Shared receipt PNG export. Only the selected folio's JSON is exported, never history. */
(() => {
  'use strict';
  function loadImg(src) {
    return new Promise(resolve => {
      const image = new Image();
      image.onload = () => resolve(image);
      image.onerror = () => resolve(null);
      image.src = src;
    });
  }
  async function saveReceipt(BK) {
    const W=900,H=980,M=44;
    const cv=document.createElement('canvas'); cv.width=W; cv.height=H;
    const x=cv.getContext('2d');
    if (!x) throw new Error('Canvas is unavailable');
    const C={oc:'#0A4A7A',oc2:'#0E6BA8',cream:'#FFF8EC',wood:'#C8A97E',ink:'#1a2a3a',mute:'#5d6b7a',sand:'#f4f1ea',line:'#e4dbc9'};
    const rr=(x0,y0,w,h,r)=>{x.beginPath();x.moveTo(x0+r,y0);x.arcTo(x0+w,y0,x0+w,y0+h,r);x.arcTo(x0+w,y0+h,x0,y0+h,r);x.arcTo(x0,y0+h,x0,y0,r);x.arcTo(x0,y0,x0+w,y0,r);x.closePath();};
    const spaced=(t,px,py,sp,fill,font)=>{x.font=font;x.fillStyle=fill;let cx=px;for(const ch of t){x.fillText(ch,cx,py);cx+=x.measureText(ch).width+sp;}};
    x.fillStyle=C.cream; x.fillRect(0,0,W,H);
    // Letterhead
    const hg=x.createLinearGradient(0,0,W,168); hg.addColorStop(0,C.oc); hg.addColorStop(1,C.oc2);
    x.fillStyle=hg; x.fillRect(0,0,W,168);
    const logo=await loadImg(BK.logo);
    if(logo){ x.save(); rr(M,32,100,100,16); x.clip(); x.drawImage(logo,M,32,100,100); x.restore(); }
    x.fillStyle='#fff'; x.font='bold 38px Georgia,serif'; x.fillText(BK.site,168,84);
    x.fillStyle='rgba(255,255,255,.8)'; x.font='18px Arial'; x.fillText(BK.addr,168,116);
    spaced('BOOKING DETAILS',642,58,2.5,'rgba(255,255,255,.72)','bold 13px Arial');
    x.strokeStyle='rgba(255,255,255,.55)'; x.lineWidth=1.5; rr(642,76,214,38,19); x.stroke();
    x.fillStyle='#fff'; x.font='bold 17px Arial'; x.textAlign='center'; x.fillText(BK.ref,749,101); x.textAlign='start';
    // Title
    x.fillStyle=C.ink; x.font='bold 34px Georgia,serif'; x.fillText(BK.title,M,228);
    x.fillStyle=C.wood; x.fillRect(M,246,812,3);
    // Detail rows (left column)
    const rows=[['Guest',BK.guest],['Phone',BK.phone],['Email',BK.email||'—'],['Room',BK.room],
      ['Check-in',BK.ci+' · from '+BK.ciT],['Check-out',BK.co+' · '+BK.nights+' night(s)'],
      ['Guests',BK.guests+' guest(s)'],['Payment',BK.pay],['Reservation fee',BK.fee],
      ['Verified paid',BK.paid],[BK.balLabel,BK.bal],['Status',BK.status]];
    let y=288;
    rows.forEach(r=>{
      spaced(String(r[0]).toUpperCase(),M,y,1.2,C.mute,'bold 11px Arial');
      x.fillStyle=C.ink; x.font='19px Arial';
      x.fillText(String(r[1]).slice(0,36),196,y);
      x.strokeStyle=C.line; x.lineWidth=1; x.beginPath(); x.moveTo(M,y+12); x.lineTo(556,y+12); x.stroke();
      y+=43;
    });
    // Room photo (right column, 4:3 matte)
    const photo=await loadImg(BK.img);
    rr(612,288,244,183,14); x.fillStyle=C.sand; x.fill();
    if(photo){
      x.save(); rr(612,288,244,183,14); x.clip();
      const s=Math.min(244/photo.width,183/photo.height);
      const dw=photo.width*s, dh=photo.height*s;
      x.drawImage(photo,612+(244-dw)/2,288+(183-dh)/2,dw,dh);
      x.restore();
    }
    // Amount card
    rr(612,491,244,150,14); x.fillStyle='#fff'; x.fill();
    x.save(); rr(612,491,244,150,14); x.clip(); x.fillStyle=C.wood; x.fillRect(612,491,244,5); x.restore();
    spaced('TOTAL FOR STAY',630,522,1.6,C.mute,'bold 11px Arial');
    x.fillStyle=C.oc; x.font='bold 32px Georgia,serif'; x.fillText(BK.total,630,560);
    const line=(l,v,yy)=>{ x.textAlign='start'; x.font='15px Arial'; x.fillStyle=C.mute; x.fillText(l,630,yy);
      x.textAlign='right'; x.font='bold 15px Arial'; x.fillStyle=C.ink; x.fillText(v,838,yy); x.textAlign='start'; };
    line('Reservation fee',BK.fee,588);
    line('Verified paid',BK.paid,609);
    line(BK.balLabel,BK.bal,630);
    x.fillStyle=C.mute; x.font='13px Arial'; x.fillText('Fee included in total.',612,724);
    if(BK.pending){ x.fillText('Expected balance applies once',612,746); x.fillText('the reservation fee is verified.',612,764); }
    // Status chip
    rr(612,660,244,34,17); x.fillStyle=C.sand; x.fill();
    x.fillStyle=C.ink; x.font='bold 12.5px Arial'; x.textAlign='center';
    x.fillText(String(BK.status).slice(0,42),734,682); x.textAlign='start';
    // Perforated ticket edge + footer
    x.strokeStyle='#d9c9a8'; x.lineWidth=2; x.setLineDash([2,7]);
    x.beginPath(); x.moveTo(M,850); x.lineTo(856,850); x.stroke(); x.setLineDash([]);
    x.fillStyle='#fff';
    x.beginPath(); x.arc(M,850,10,0,Math.PI*2); x.fill();
    x.beginPath(); x.arc(856,850,10,0,Math.PI*2); x.fill();
    x.fillStyle=C.ink; x.font='bold 20px Georgia,serif'; x.fillText(BK.footTitle,M,890,812);
    x.fillStyle=C.mute; x.font='16px Arial'; x.fillText(BK.note,M,916,812);
    spaced(('CHECK-IN '+BK.ciT+'   ·   CHECK-OUT '+BK.coT).toUpperCase(),M,946,1.4,'#8a7a63','bold 11.5px Arial');
    const a=document.createElement('a'); a.download='booking-'+BK.id+'.png'; a.href=cv.toDataURL('image/png'); a.click();
  }
  document.addEventListener('click', async ev => {
    const btn = ev.target.closest && ev.target.closest('[data-save-receipt]');
    if (!btn) return;
    const receipt = btn.closest('[data-booking-receipt]');
    if (!receipt) return;
    ev.preventDefault();
    if (btn.disabled) return;
    const label = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Preparing…';
    try {
      const payload = receipt.querySelector('[data-receipt-data]');
      if (!payload) throw new Error('Receipt data is unavailable');
      await saveReceipt(JSON.parse(payload.textContent));
    } catch (error) {
      if (typeof window.showToast === 'function') {
        window.showToast('Could not save the receipt. Please try again.', 'danger');
      }
    } finally {
      btn.disabled = false;
      btn.textContent = label;
    }
  });
})();
