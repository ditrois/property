"""Read data only from the private component; never extract/execute private code."""
import argparse
import gzip
import hashlib
import io
import json
import os
from pathlib import Path, PurePosixPath
import re
import stat
import tarfile

REPO=1078603133
PUBLIC=1494898489
OWNER=101233630
ALIASES={'ditrois/property','ditrois/property-private'}
REPOSITORY_KEY='JS_62816c580e07d887e2b95dec'
TARGET='runtime/config/operator.json'

def need(value,message):
    if not value:raise ValueError(message)

def bounded(path,limit):
    fd=os.open(path,os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK)
    with os.fdopen(fd,'rb') as stream:
        info=os.fstat(stream.fileno())
        need(stat.S_ISREG(info.st_mode) and 0<info.st_size<=limit,'Bounded regular input required')
        raw=stream.read(limit+1)
        need(len(raw)==info.st_size,'Input changed or exceeded its limit')
        return raw

def identity(repo):
    need(repo.get('id')==REPO and repo.get('owner',{}).get('id')==OWNER
        and repo.get('private') is True and repo.get('archived') is False
        and repo.get('full_name') in ALIASES,'Wrong private operating data repository')
    return repo['full_name']

def prepare(manifest,raw,repo,keys):
    actual=identity(repo)
    need(manifest.get('schema')==1 and manifest.get('kind')=='private-runtime-data-and-validation-component'
        and manifest.get('private_repository_id')==REPO and manifest.get('public_repository_id')==PUBLIC
        and manifest.get('application_code_in_private_layer') is False and manifest.get('runtime_code_overrides')==0,
        'Private data-only component required')
    need(type(raw) is bytes and 0<len(raw)<=4_000_000,'Oversized private component')
    need(hashlib.sha256(raw).hexdigest()==manifest.get('archive_sha256')
        and hashlib.sha1(b'blob '+str(len(raw)).encode()+b'\0'+raw).hexdigest()==manifest.get('archive_git_blob'),
        'Private component hash/Git blob differs')
    need(type(keys) is set and REPOSITORY_KEY in keys and 1<=len(keys)<=30
        and all(re.fullmatch(r'JS_[a-f0-9]{24}',key) for key in keys),'Unreviewed operating data key set')
    with gzip.GzipFile(fileobj=io.BytesIO(raw)) as stream:expanded=stream.read(32_000_001)
    need(len(expanded)<=32_000_000,'Expanded private data limit')
    found=None;names=set()
    with tarfile.open(fileobj=io.BytesIO(expanded),mode='r:') as archive:
        rows=archive.getmembers();need(1<len(rows)<=2000,'Private member inventory limit')
        for row in rows:
            name=PurePosixPath(row.name)
            need(row.isfile() and not name.is_absolute() and '..' not in name.parts
                and name.as_posix()==row.name and row.name not in names and row.size<=1_000_000,
                'Unsafe, duplicate, or oversized private archive member')
            names.add(row.name)
            if row.name==TARGET:found=archive.extractfile(row).read()
    need(found is not None,'Operating JSON is missing')
    data=json.loads(found);source=data.get('extension',{}).get('javascript',{})
    need(type(source) is dict and all(type(source.get(key)) is str and source[key].strip() for key in keys),
        'Required ingestion data is missing or not text')
    need(source[REPOSITORY_KEY] in ALIASES,'Configured ingestion repository is not the private tracker')
    selected={key:source[key] for key in sorted(keys)}
    # Metadata adapter in disposable private CI only. Never change stored
    # operator data, GitHub headers, production configuration or historical IDs.
    selected[REPOSITORY_KEY]=actual
    return {'extension':{'javascript':selected}}

def main():
    parser=argparse.ArgumentParser(description=__doc__)
    for name in ['manifest','archive','repository','keys','module']:parser.add_argument('--'+name,type=Path,required=True)
    args=parser.parse_args()
    for path in [args.manifest,args.archive,args.repository,args.keys]:
        need(path.is_file() and not path.is_symlink(),'Direct bounded input files required')
    keys=set(json.loads(bounded(args.keys,4096)))
    data=prepare(json.loads(bounded(args.manifest,32768)),bounded(args.archive,4_000_000),json.loads(bounded(args.repository,65536)),keys)
    module=args.module.resolve(strict=True);need(module==args.module.absolute(),'Direct public module directory required')
    root=module/'runtime';need(not os.path.lexists(root),'Public checkout must not contain private runtime data')
    os.umask(0o077);root.mkdir(mode=0o700);(root/'config').mkdir(mode=0o700)
    target=root/'config/operator.json'
    with target.open('xb') as stream:
        stream.write(json.dumps(data,sort_keys=True,separators=(',',':')).encode());stream.flush();os.fchmod(stream.fileno(),0o600);os.fsync(stream.fileno())
    print(json.dumps({'data_only':True,'selected_keys':len(keys),'private_code_executed':False,'stored_data_modified':False}))

if __name__=='__main__':main()
