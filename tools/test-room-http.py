import json
import re
import urllib.request
from pathlib import Path

BASE = 'http://127.0.0.1:8098'
TOKEN = 'room-media-local-qa'
ROOT = Path(__file__).resolve().parent.parent

def request(route, fields, files=()):
    boundary = 'eavs-media-test-boundary'
    parts = []
    for name, value in fields.items():
        parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{name}"\r\n\r\n{value}\r\n'.encode())
    for name, filename, content in files:
        parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{name}"; filename="{filename}"\r\nContent-Type: image/jpeg\r\n\r\n'.encode() + content + b'\r\n')
    parts.append(f'--{boundary}--\r\n'.encode())
    req = urllib.request.Request(BASE + route + '?token=' + TOKEN, data=b''.join(parts), headers={'Content-Type': 'multipart/form-data; boundary=' + boundary})
    with urllib.request.urlopen(req) as response:
        return response.read().decode()

html = request('/admin/rooms.php', {'action':'update','id':'1','room_name':'','color':'Blue','capacity':'10','price':'3000','room_form_end':'1'})
edit = html.split('id="editRoom"', 1)[1].split('</form>', 1)[0]
labels = re.findall(r'name="amenity_label\[\]"[^>]*value="([^"]*)"', edit)
assert labels and all(label == '' for label in labels), 'Failed save restored deliberately removed amenities'
print('PASS failed save preserves intentionally empty amenities')
assert any('class="re-photo-view"' in block and '<img' in block for block in re.findall(r'<noscript>(.*?)</noscript>', edit, re.S)), 'Saved main photos need server-rendered no-JS previews'
print('PASS saved main photos render without JavaScript')
photo = (ROOT / 'assets/images/logo.jpg').read_bytes()
for route, files in [
    ('/rollback', [('profile','valid.jpg',photo),('cover','bad.jpg',b'not an image')]),
    ('/write-failure', [('gallery_outside[]','valid.jpg',photo),('gallery_kitchen[]','valid.jpg',photo)]),
    ('/create', [('cover','cover.jpg',photo),('gallery_outside[]','outside.jpg',photo),('gallery_kitchen[]','kitchen.jpg',photo)])
]:
    result = json.loads(request(route, {}, files))
    assert result['ok'], result
    print(f"PASS {route}: {result['checks']} real-upload assertions")
