import {esc} from './pages.mjs';
import {form,hidden,check,hash} from './accounts.mjs';

const palette={pine:'#12644b',blue:'#244fa6',plum:'#703369',slate:'#344455'};
const date=value=>new Date(value).toISOString().slice(0,16).replace('T',' ')+' UTC';
export function printable(db){
  db.exec(`
    CREATE TABLE IF NOT EXISTS report_brand(
      team INTEGER PRIMARY KEY REFERENCES teams ON DELETE CASCADE,
      name TEXT NOT NULL,color TEXT NOT NULL
    );
    CREATE TABLE IF NOT EXISTS review_identity(
      review INTEGER PRIMARY KEY REFERENCES reviews ON DELETE CASCADE,
      name TEXT NOT NULL,color TEXT NOT NULL
    );
    CREATE TRIGGER IF NOT EXISTS capture_report_identity AFTER INSERT ON reviews
    BEGIN
      INSERT INTO review_identity(review,name,color)
      SELECT NEW.id,b.name,b.color FROM report_brand b JOIN projects p ON p.team=b.team WHERE p.id=NEW.project;
    END;
  `);
  const revision=team=>hash(JSON.stringify(db.prepare('SELECT name,color FROM report_brand WHERE team=?').get(team)??null));
  function settings(team){
    const current=db.prepare('SELECT name,color FROM report_brand WHERE team=?').get(team);
    const choices=Object.keys(palette).map(name=>'<option '+(current?.color===name?'selected':'')+'>'+name+'</option>').join('');
    return '<details><summary>Client report branding</summary><p>New requests use this identity. Leave the agency name blank to return to neutral reports. Existing reports keep their original branding.</p>'+
      form('/branding',hidden('team',team)+hidden('branding_revision',hash(JSON.stringify(current??null)))+'<label>Agency name<input maxlength="80" name="name" value="'+esc(current?.name)+'"></label>'+
        '<label>Accent color<select name="color">'+choices+'</select></label>','Save branding')+'</details>';
  }
  function save(team,data){
    const color=data.get('color');
    const name=data.get('name')?.trim();
    check(typeof name==='string'&&name.length<=80&&Object.hasOwn(palette,color));
    check(data.get('branding_revision')===revision(team),409);
    if(!name)return db.prepare('DELETE FROM report_brand WHERE team=?').run(team);
    db.prepare('INSERT INTO report_brand VALUES(?,?,?) ON CONFLICT(team) DO UPDATE SET name=excluded.name,color=excluded.color').run(team,name,color);
  }
  function render(res,review,url,status){
    const brand=db.prepare('SELECT name,color FROM review_identity WHERE review=?').get(review.id);
    const accent=palette[brand?.color]||palette.slate;
    const title='Release review #'+review.id;
    const css=`
      *{box-sizing:border-box} body{font:16px/1.55 system-ui,sans-serif;color:#172738;margin:0}
      main{max-width:800px;margin:5vh auto;padding:0 5%;overflow-wrap:anywhere}
      header{border-top:6px solid ${accent};padding:20px 0;border-bottom:1px solid #d9dfe3}
      strong,a,h2{color:${accent}} h1{font-size:clamp(2rem,6vw,3rem);line-height:1.1;margin:.35em 0}
      h2{font-size:1.15rem;margin:1.8em 0 .35em;break-after:avoid}
      p{white-space:pre-wrap;margin:0 0 .7em} code{display:block;font-size:.94em}
      aside,footer{font-size:.88rem;padding:14px 0;margin-top:28px;border-top:1px solid #d9dfe3}
      @page{margin:18mm} @media print{aside{display:none}main{margin:0;padding:0}body{font-size:11pt}header,code,footer{break-inside:avoid}}
    `;
    res.writeHead(200,{'Content-Type':'text/html; charset=utf-8','X-Robots-Tag':'noindex, noarchive'});
    return res.end('<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'+
      title+'</title><style>'+css+'</style><main><header><strong>'+esc(brand?.name||'Release record')+'</strong><h1>'+title+
      '</h1><p>'+esc(url)+'</p>Requested '+date(review.created)+'</header><h2>Release summary</h2><p>'+esc(review.summary)+
      '</p><h2>ZIP SHA-256</h2><code>'+esc(review.digest)+'</code><h2>'+esc(status)+'</h2>'+
      (review.decision?'<p>'+date(review.decided)+'</p><p>'+esc(review.reason)+'</p>':'<p>No decision recorded.</p>')+
      '<footer>This decision applies only to the specified archive. Deployment and file installation are separate steps.</footer>'+
      '<aside><a href="/review?id='+review.id+'">Back to review</a> · Use Print or Save as PDF. Disable browser headers and footers to hide the page address.</aside></main></html>');
  }
  return {settings,save,render};
}
