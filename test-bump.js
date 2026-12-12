const assert=require('node:assert/strict')
const {bump}=require('./bump')
async function test(){
  for(const at of ['2026-12-13T19:00:00Z','2026-07-13T18:00:00Z']){
    const now=Date.parse(at), calls=[]
    const original={id:'old',enabled:true,day:'2026-01-01'}
    let state=original,last='other',notice=false,fail=false
    const channel={id:'room',guild:{channels:{fetch:async()=>({lastMessageId:last})}},
      send:async msg=>{assert.equal(msg.flags,4096);calls.push('post');return {id:'new'}},
      messages:{fetch:async()=>notice?{type:6,reference:{messageId:'old'}}:{type:0},
        pin:async id=>{calls.push('pin '+id); if(fail)throw Error('failed')},
        delete:async id=>calls.push('delete '+id)}}
    const tick=(time,pinned=false)=>bump(channel,state,{},s=>state=s,()=>{},pinned,time)
    await tick(now-1)
    await tick(now-14*3600000)
    await tick(now+9*3600000)
    assert.deepEqual(calls,[])
    await tick(now)
    await tick(now+60000)
    assert.deepEqual(calls.splice(0),['post','pin new','delete old'])
    assert.equal(state.id,'new')
    state=original
    fail=true
    await assert.rejects(tick(now))
    assert.equal(state.id,'old')
    assert.deepEqual(calls.splice(0),['post','pin new','delete new'])
    state=original
    fail=false
    last='old'
    await tick(now)
    assert.deepEqual(calls.splice(0),['pin old'])
    state=original
    last='notice'
    notice=true
    await tick(now,true)
    assert.deepEqual(calls,[])
  }
  console.log('2 PM Eastern, DST, silent repost, pin notice, skip and rollback passed.')
}
test()
