"""Read-only integration check for an installed GDPS protocol endpoint."""
import json,sys,urllib.request
base=sys.argv[1].rstrip('/')
for wire in ['v0.1.1','v0.1.2']:
    req=urllib.request.Request(base+'/versus2/index.php?route=release',headers={'X-Versus-Version':wire})
    with urllib.request.urlopen(req,timeout=10) as r:
        body=json.load(r)
        assert body['version']==wire==r.headers['X-Versus-Latest'], 'Supported client would be incorrectly blocked'
        assert body['latestPackageVersion']=='v0.1.4'
print('PASS: both supported client protocols pass the release gate independently of package version.')
