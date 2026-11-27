import {readFileSync,existsSync,readdirSync,statSync,mkdirSync,cpSync,rmSync} from 'node:fs'
import {resolve,join,relative} from 'node:path'
import {fileURLToPath} from 'node:url'
import {zipEntries,readVersion} from './package-extension.mjs'

const root=resolve(fileURLToPath(new URL('..', import.meta.url)))
const {name,version}=readVersion(root)
// The public build is authoritative: ship the freshly compiled UI, not a
// preexisting bundle copied into the source projection.
const builtUi=join(root,'assets/admin')
if (!existsSync(builtUi) || !statSync(builtUi).isDirectory())
  throw new Error('The public UI build did not create assets/admin')
const publicUi=join(root,'public/admin')
rmSync(publicUi,{recursive:true,force:true})
mkdirSync(publicUi,{recursive:true})
cpSync(builtUi,publicUi,{recursive:true})
const runtime=['composer.json','config','templates','translations','public','src/php','LICENSE','TRADEMARKS.md','THIRD_PARTY_NOTICES.txt']
function files(path) {
  if(!existsSync(path))throw new Error(`Missing required public runtime resource ${path}`)
  return statSync(path).isDirectory()?readdirSync(path).sort().flatMap(n=>files(join(path,n))):[path]
}
const entries=runtime.flatMap(s=>files(join(root,s))).map(path=>({path,name:relative(root,path).replaceAll('\\','/')}))
zipEntries(entries,resolve(root,'dist',`${name}-${version}.zip`))
