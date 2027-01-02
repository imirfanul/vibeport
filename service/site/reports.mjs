import {check} from './accounts.mjs';
import {esc} from './pages.mjs';

const day=86400000;
const date=ms=>new Date(ms).toISOString().slice(0,10);
function parse(value){
  check(/^\d{4}-\d{2}-\d{2}$/.test(value));
  const at=Date.parse(value+'T00:00:00Z');
  check(Number.isFinite(at)&&date(at)===value);
  return at;
}
function csvCell(value){
  const s=String(value);
  const safe=typeof value==='string'&&/^\s*[=+@-]/.test(s)?"'"+s:s;
  return '"'+safe.replaceAll('"','""')+'"';
}
const line=values=>values.map(csvCell).join(',')+'\r\n';

export function reports(db){
  db.exec(`
    CREATE TABLE IF NOT EXISTS daily_usage(
      day TEXT NOT NULL,plan TEXT NOT NULL,checks INTEGER NOT NULL,activations INTEGER NOT NULL,
      PRIMARY KEY(day,plan)
    );`);
  const all=(q,...args)=>{
    try{return db.prepare(q).all(...args);}
    catch(error){
      // Never include SQL, invoice IDs, query parameters or account data in logs.
      console.error(JSON.stringify({event:'report_query_failed',at:new Date().toISOString()}));
      throw error;
    }
  };
  return ({user,owner,url,req,res,page,redirect})=>{
    if(!user)return redirect('/login');
    check(owner,403);
    check(req.method==='GET',405);
    const params=url.searchParams;
    const end=parse(params.get('to')??date(Date.now()));
    const start=parse(params.get('from')??date(end-29*day));
    check(start<=end&&end-start<366*day);
    const from=date(start),to=date(end);
    const file=params.get('csv');
    const usage=all('SELECT * FROM daily_usage WHERE day BETWEEN ? AND ? ORDER BY day,plan',from,to);
    const first=all('SELECT min(day) first FROM daily_usage')[0].first;
    const coverage=first?'First recorded check on '+esc(first)+' UTC. Earlier activity was not backfilled.':'No successful checks recorded yet.';
    const filter=' FROM payments WHERE received>=? AND received<?';
    const args=[start,end+day];
    const totals=all('SELECT currency,count(*) n,sum(amount) amount'+filter+' GROUP BY currency ORDER BY currency',...args);
    if(file!==null){
      check(['invoices','usage'].includes(file));
      const invoices=file==='invoices';
      if(invoices&&totals.reduce((sum,t)=>sum+t.n,0)>10000)
        return page('Shorten the report','<h1>Choose a shorter range</h1><p>Each export can contain up to 10,000 invoices.</p><a href="/manage/reports">Reports</a>',413);
      const rows=invoices?all('SELECT invoice,received,currency,amount'+filter+' ORDER BY received,invoice LIMIT 10001',...args):usage;
      check(rows.length<=10000,413);
      let result=line(invoices?['invoice','received_utc','currency','amount_minor']:['day_utc','plan','successful_checks','new_assignments']);
      for(const r of rows)result+=line(invoices?[r.invoice,new Date(r.received).toISOString(),r.currency.toUpperCase(),r.amount]:
        [r.day,r.plan,r.checks,r.activations]);
      res.writeHead(200,{'Content-Type':'text/csv; charset=utf-8','Content-Disposition':'attachment; filename="vibeport-'+file+'-'+from+'-'+to+'.csv"'});
      return res.end(result);
    }
    const link=kind=>'<a class="btn" href="/manage/reports?from='+from+'&amp;to='+to+'&amp;csv='+kind+'">Download '+kind+' CSV</a>';
    const plans=new Map();
    for(const r of usage){
      const p=plans.get(r.plan)??{checks:0,activations:0};
      p.checks+=r.checks;p.activations+=r.activations;
      plans.set(r.plan,p);
    }
    const row=(a,b)=>'<div class="row"><strong>'+esc(a)+'</strong><span>'+esc(b)+'</span></div>';
    const money=totals.map(t=>row(t.currency.toUpperCase(),t.n+' invoices · '+t.amount+' minor units')).join('');
    const sites=Array.from(plans,([name,p])=>row(name,p.checks+' checks · '+p.activations+' new assignments')).join('');
    return page('Reports','<a href="/manage">Operations</a><h1>Reports</h1><p>Inclusive UTC dates, up to 366 days.</p>'+
      '<form class="actions" method="get" action="/manage/reports"><label>From<input type="date" required name="from" value="'+from+'"></label>'+
      '<label>Through<input type="date" required name="to" value="'+to+'"></label><button>Apply dates</button></form>'+
      '<section class="panel section"><h2>Paid invoices</h2><p>Gross payments recorded by invoice events. Excludes refunds and fees. Amounts use each currency’s minor unit.</p>'+
      (money||'<p>No payments in this period.</p>')+link('invoices')+'</section>'+
      '<section class="panel"><h2>License activity</h2><p>'+coverage+'</p><p>Successful server checks and newly assigned slots. Reassigning a released slot counts again. Cached WordPress checks are excluded.</p>'+
      (sites||'<p>No license activity in this period.</p>')+link('usage')+'</section>');
  };
}
