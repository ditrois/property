import copy
import gzip
import hashlib
import importlib.util
import io
import json
from pathlib import Path
import tarfile
import unittest

spec=importlib.util.spec_from_file_location('ingest_data',Path(__file__).with_name('auction-ingest-data.py'))
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)

class DataTests(unittest.TestCase):
    def setUp(self):
        self.repo={'id':m.REPO,'owner':{'id':m.OWNER},'private':True,'archived':False,'full_name':'ditrois/property-private'}
        self.keys={m.REPOSITORY_KEY,'JS_'+'a'*24}
        self.data={'extension':{'javascript':{m.REPOSITORY_KEY:'ditrois/property','JS_'+'a'*24:'synthetic text','unused_secret':'must never leave the input object'}}}
    def bundle(self,entries=None):
        entries=entries or [(m.TARGET,json.dumps(self.data).encode(),None),('PRIVATE_RUNTIME_SCOPE.json',b'{}',None)]
        raw=io.BytesIO()
        with tarfile.open(fileobj=raw,mode='w') as archive:
            for name,value,kind in entries:
                row=tarfile.TarInfo(name);row.size=len(value)
                if kind is not None:row.type=kind
                archive.addfile(row,io.BytesIO(value))
        body=gzip.compress(raw.getvalue(),mtime=0)
        manifest={'schema':1,'kind':'private-runtime-data-and-validation-component','private_repository_id':m.REPO,'public_repository_id':m.PUBLIC,'application_code_in_private_layer':False,'runtime_code_overrides':0,'archive_sha256':hashlib.sha256(body).hexdigest(),'archive_git_blob':hashlib.sha1(b'blob '+str(len(body)).encode()+b'\0'+body).hexdigest()}
        return manifest,body
    def prepare(self,manifest=None,raw=None,repo=None,keys=None):
        if manifest is None:manifest,raw=self.bundle()
        return m.prepare(manifest,raw,self.repo if repo is None else repo,self.keys if keys is None else keys)
    def test_valid_current_and_legacy_private_names(self):
        for name in m.ALIASES:
            repo=self.repo|{'full_name':name};data=self.prepare(repo=repo)
            self.assertEqual(data['extension']['javascript'][m.REPOSITORY_KEY],name)
            self.assertEqual(set(data['extension']['javascript']),self.keys)
            self.assertNotIn('unused_secret',json.dumps(data))
        self.assertEqual(self.data['extension']['javascript'][m.REPOSITORY_KEY],'ditrois/property')
    def test_each_identity_boundary(self):
        for change in [{'id':m.PUBLIC},{'private':False},{'archived':True},{'owner':{'id':1}},{'full_name':'ditrois/elsewhere'}]:
            with self.subTest(change=change),self.assertRaises(ValueError):self.prepare(repo=self.repo|change)
    def test_manifest_boundary(self):
        original,raw=self.bundle()
        for change in [{'schema':2},{'private_repository_id':m.PUBLIC},{'application_code_in_private_layer':True},{'runtime_code_overrides':1},{'kind':'code'},{'public_repository_id':1}]:
            with self.subTest(change=change),self.assertRaises(ValueError):self.prepare(original|change,raw)
    def test_hash_and_git_binding(self):
        manifest,raw=self.bundle()
        for value in [manifest|{'archive_sha256':'0'*64},manifest|{'archive_git_blob':'0'*40}]:
            with self.assertRaises(ValueError):self.prepare(value,raw)
        with self.assertRaises(ValueError):self.prepare(manifest,raw+b'changed')
    def test_path_link_duplicate_members(self):
        good=(m.TARGET,json.dumps(self.data).encode(),None)
        for bad in [('../outside',b'{}',None),('/outside',b'{}',None),('link',b'',tarfile.SYMTYPE),good]:
            manifest,raw=self.bundle([good,bad])
            with self.subTest(bad=bad[0]),self.assertRaises(ValueError):self.prepare(manifest,raw)
    def test_missing_data_wrong_repository_and_type(self):
        for data in [{},{'extension':{'javascript':{}}},{'extension':{'javascript':{m.REPOSITORY_KEY:'other/repo','JS_'+'a'*24:'x'}}},{'extension':{'javascript':{m.REPOSITORY_KEY:'ditrois/property','JS_'+'a'*24:1}}}]:
            self.data=data
            with self.assertRaises(ValueError):self.prepare()
    def test_expanded_bound(self):
        raw=gzip.compress(b'0'*32_000_001,mtime=0)
        manifest,_=self.bundle();manifest.update(archive_sha256=hashlib.sha256(raw).hexdigest(),archive_git_blob=hashlib.sha1(b'blob '+str(len(raw)).encode()+b'\0'+raw).hexdigest())
        with self.assertRaises(ValueError):self.prepare(manifest,raw)
    def test_key_inventory_is_not_caller_arbitrary_data(self):
        for keys in [set(),{'JS_'+'a'*24},{m.REPOSITORY_KEY,'tokens.secret'}]:
            with self.assertRaises(ValueError):self.prepare(keys=keys)

if __name__=='__main__':unittest.main()
