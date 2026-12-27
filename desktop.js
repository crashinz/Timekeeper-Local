'use strict'
const fs = require('node:fs')
const path = require('node:path')
const { spawn, spawnSync } = require('node:child_process')
const { createInterface } = require('node:readline')

function phpRuntime() {
  const portable = path.join(__dirname,'runtime','php.exe')
  const exe = process.env.TIMEKEEPER_PHP || (fs.existsSync(portable) ? portable : 'php')
  const env = {...process.env}
  delete env.DISCORD_TOKEN
  const probe = spawnSync(exe,['-r','echo json_encode([PHP_VERSION_ID,PHP_INT_SIZE,PHP_BINARY,extension_loaded("mbstring"),extension_loaded("zlib")]);'],{env,windowsHide:true,encoding:'utf8'})
  if(probe.status!==0) throw Error('Install 64-bit PHP or put php.exe and its distribution in runtime. See README.')
  const [version,size,bin,mb,zlib] = JSON.parse(probe.stdout)
  if(version<80100 || size!==8 || !zlib) throw Error('64-bit PHP 8.1+ with zlib is required.')
  const args = ['-d','display_errors=stderr','-d','log_errors=0']
  if(!mb) args.push('-d','extension_dir='+path.join(path.dirname(bin),'ext'),'-d','extension=mbstring')
  if(spawnSync(bin,[...args,'-r','exit(extension_loaded("mbstring")?0:1);'],{env,windowsHide:true}).status!==0)
    throw Error('Enable mbstring for the PHP CLI. See README.')
  return {bin,args,env}
}

// Separate workers let private commands proceed while Discord rate-limits background jobs.
function createEngine(cfg,rest,folder=path.join(__dirname,'engine')) {
  const {bin,args,env} = phpRuntime()
  return function run(op,interaction) {
    return new Promise((resolve,reject)=>{
      const worker=spawn(bin,[...args,path.join(folder,'desktop.php')],{env,windowsHide:true,stdio:['pipe','pipe','ignore']})
      let result
      const abort=err=>{worker.kill();reject(err)}
      worker.on('error',abort)
      worker.stdin.on('error',abort)
      worker.on('close',code=>{
        if(code===0 && result)resolve(result)
        else reject(Error('Timer worker stopped unexpectedly. Check PHP and folder access.'))
      })
      const send=data=>worker.stdin.write(JSON.stringify(data)+'\n')
      createInterface({input:worker.stdout,crlfDelay:Infinity}).on('line',async line=>{
        try {
          const msg=JSON.parse(line)
          if('failed' in msg){
            const error=Error('Timer worker failed at '+msg.source)
            error.code=msg.failed
            reject(error)
          } else if(msg.request){
            const [method,route,body]=msg.request
            try {
              const data=await rest[method.toLowerCase()](route,body===null?{}:{body})
              send({data:data??[]})
            } catch(error){send({error:Number(error.code)||error.status||500})}
          } else result=msg
        } catch(error){abort(error)}
      })
      send({cfg,op,interaction})
    })
  }
}

async function answer(i,run,rest,onChange){
  const { Routes } = require('discord.js')
  const {id,application_id,guild_id,channel_id,type,member,data}=i
  const payload={id,application_id,guild_id,channel_id,type,data,message:{flags:i.message?.flags??0},
    member:{user:{id:member?.user?.id},permissions:member?.permissions??'0'}}
  let response
  try {
    const {result,next}=await run('command',payload)
    response=result
    if(type!==4)onChange(next)
  } catch(error){
    const body=type===4?{type:8,data:{choices:[]}}:{type:4,data:{flags:64,content:'Command failed. Check the timer before retrying.'}}
    await rest.post(Routes.interactionCallback(id,i.token),{body,auth:false})
    throw error
  }
  const {csv,png,...body}=response
  const options={body,auth:false}
  if(png){
    body.data.attachments=[{id:0,filename:png.name}]
    options.files=[{data:Buffer.from(png.data,'base64'),name:png.name,contentType:'image/png'}]
  } else if(csv!==undefined){
    body.data.attachments=[{id:0,filename:'streaks.csv'}]
    options.files=[{data:Buffer.from(csv),name:'streaks.csv',contentType:'text/csv'}]
  }
  await rest.post(Routes.interactionCallback(id,i.token),options)
}

module.exports={createEngine,answer,phpRuntime}
