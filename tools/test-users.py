import http.cookiejar
import os
import re
import subprocess
import time
import urllib.parse
import urllib.request
import uuid

BASE = 'http://localhost/EAVS%20Homestay%20Website%20Development'
MIRROR = r'C:\xampp\htdocs\EAVS Homestay Website Development'
MYSQL = r'C:\xampp\mysql\bin\mysql.exe'
PHP = r'C:\xampp\php\php.exe'
PROFILE_DIR = os.path.join(MIRROR, 'assets', 'images', 'profiles')
PHOTO = os.path.join(MIRROR, 'assets', 'images', 'logo.jpg')
opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
opener.open(BASE + '/admin/login.php', urllib.parse.urlencode({'username': 'admin', 'password': '123'}).encode()).read()
page = opener.open(BASE + '/admin/users.php').read().decode()
assert 'Create account' in page, 'Local demo login failed'
assert not re.search(r'Warning:|Fatal error:|Notice:|\?>', page), 'Rendered PHP leak'

rows = re.findall(r'<span class="usr-id">USR-(\d+)</span>', page)
assert rows, 'User register is empty'
owner_id = subprocess.check_output(
    [MYSQL, '-u', 'root', '-N', '-e', "USE eavs_homestay; SELECT id FROM admins WHERE username='admin';"]
).decode().strip()
for uid in rows:
    assert 'data-bs-target="#uv' + str(int(uid)) + '"' in page, 'USR-' + uid + ' has no See details action'
assert 'id="ue' + owner_id + '"' not in page, 'Your own account must be edited in Settings, not Users'
assert '#a-camera' in page or 'a-camera' in page
print('PASS every row has See details and your own account has no edit modal')

# Self edits must be refused server-side even if the modal is missing.
self_guard = opener.open(BASE + '/admin/users.php', urllib.parse.urlencode({
    'edit_user': owner_id, 'username': 'admin', 'first_name': 'Should', 'last_name': 'NotSave',
    'email': 'nope@example.com', 'phone': '0917 123 4567',
}).encode()).read().decode()
assert 'Use Settings' in self_guard and 'My profile' in self_guard
still = subprocess.check_output([MYSQL, '-u', 'root', '-N', '-e', "USE eavs_homestay; SELECT name,email FROM admins WHERE id=" + owner_id + ";"]).decode()
assert 'Should' not in still and 'nope@example.com' not in still, 'Self edit guard did not hold'
print('PASS self-edit is refused without changing the account')

# Self-seeding fixture account so the test never edits real staff records.
username = 'usrbot' + uuid.uuid4().hex[:6]
email = username + '@example.com'
boundary = '----usrbot' + uuid.uuid4().hex
parts = []
for key, value in [('new_user', '1'), ('username', username), ('password', 'StartPass!1'),
                   ('role', 'staff'), ('first_name', 'Test'), ('mi', 'B.'),
                   ('last_name', 'Bot'), ('email', email), ('phone', '09171234567')]:
    parts.append(('--' + boundary + '\r\nContent-Disposition: form-data; name="' + key + '"\r\n\r\n' + value + '\r\n').encode())
parts.append(('--' + boundary + '\r\nContent-Disposition: form-data; name="photo"; filename="avatar.jpg"\r\nContent-Type: image/jpeg\r\n\r\n').encode())
with open(PHOTO, 'rb') as fh:
    parts.append(fh.read())
parts.append(b'\r\n--' + boundary.encode() + b'--\r\n')
created = opener.open(urllib.request.Request(
    BASE + '/admin/users.php', data=b''.join(parts),
    headers={'Content-Type': 'multipart/form-data; boundary=' + boundary})).read().decode()
assert 'Account created for' in created, 'Fixture account was not created'

fixture_id = subprocess.check_output(
    [MYSQL, '-u', 'root', '-N', '-e', "USE eavs_homestay; SELECT id FROM admins WHERE username='" + username + "';"]
).decode().strip()
assert fixture_id, 'Fixture account row missing'
fixture_photo = subprocess.check_output(
    [MYSQL, '-u', 'root', '-N', '-e', "USE eavs_homestay; SELECT photo FROM admins WHERE id=" + fixture_id + ";"]
).decode().strip()
assert fixture_photo and os.path.exists(os.path.join(MIRROR, fixture_photo)), 'Fixture photo not stored'

page = opener.open(BASE + '/admin/users.php').read().decode()
assert 'id="uv' + fixture_id + '"' in page and 'id="ue' + fixture_id + '"' in page
edit = re.search(r'<div class="modal fade" id="ue' + fixture_id + r'"(.*?)</form>', page, re.S).group(1)
assert 'id="euPhoto' + fixture_id + '"' in edit and 'data-profile-photo' in edit
assert 'name="remove_photo"' in edit and 'data-avatar-prev' in edit
for field in ['first_name', 'mi', 'last_name', 'email', 'username', 'phone', 'role']:
    assert 'name="' + field + '"' in edit, 'Edit form missing ' + field
assert 'name="current_password"' in edit and 'name="new_password"' in edit and 'name="confirm_password"' in edit
assert 'data-pw-meter="euPw' + fixture_id + '"' in edit
assert 'Leave all three empty to keep the current password.' in edit
view = page.split('id="uv' + fixture_id + '"', 1)[1].split('id="ue' + fixture_id + '"', 1)[0]
assert 'Account details' in view and '@' + username in view and email in view
assert 'type="password"' not in view and 'name="new_password"' not in view
print('PASS edit modal mirrors Settings profile fields and the view is read-only')

# A wrong own-password must not change the target password.
before_hash = subprocess.check_output(
    [MYSQL, '-u', 'root', '-N', '-e', "USE eavs_homestay; SELECT password_hash FROM admins WHERE id=" + fixture_id + ";"]
).decode().strip()
wrong = opener.open(BASE + '/admin/users.php', urllib.parse.urlencode({
    'edit_user': fixture_id, 'username': username, 'first_name': 'Test', 'mi': 'B.',
    'last_name': 'Bot', 'email': email, 'phone': '+63 917 123 4567', 'role': 'staff',
    'current_password': 'wrong-pass', 'new_password': 'NewPass!23', 'confirm_password': 'NewPass!23',
}).encode()).read().decode()
assert 'Your own password is incorrect' in wrong
assert subprocess.check_output(
    [MYSQL, '-u', 'root', '-N', '-e', "USE eavs_homestay; SELECT password_hash FROM admins WHERE id=" + fixture_id + ";"]
).decode().strip() == before_hash, 'Wrong password changed the hash'
print('PASS a wrong admin password cannot reset a user password')

# Real edit: details, role, new photo and password in one save.
new_photo = None
boundary = '----usrbot' + uuid.uuid4().hex
parts = []
for key, value in [('edit_user', fixture_id), ('username', username), ('first_name', 'Updated'),
                   ('mi', 'C.'), ('last_name', 'Staffer'), ('email', email),
                   ('phone', '+63 917 123 4567'), ('role', 'admin'),
                   ('current_password', '123'), ('new_password', 'NewPass!23'),
                   ('confirm_password', 'NewPass!23')]:
    parts.append(('--' + boundary + '\r\nContent-Disposition: form-data; name="' + key + '"\r\n\r\n' + value + '\r\n').encode())
parts.append(('--' + boundary + '\r\nContent-Disposition: form-data; name="photo"; filename="new.jpg"\r\nContent-Type: image/jpeg\r\n\r\n').encode())
with open(PHOTO, 'rb') as fh:
    parts.append(fh.read())
parts.append(b'\r\n--' + boundary.encode() + b'--\r\n')
updated = opener.open(urllib.request.Request(
    BASE + '/admin/users.php', data=b''.join(parts),
    headers={'Content-Type': 'multipart/form-data; boundary=' + boundary})).read().decode()
assert 'Account updated for Updated C. Staffer' in updated and 'Password changed.' in updated
record = subprocess.check_output(
    [MYSQL, '-u', 'root', '-N', '-e',
     "USE eavs_homestay; SELECT name,email,phone,role,photo,password_hash FROM admins WHERE id=" + fixture_id + ";"]
).decode().strip().split('\t')
assert record[0] == 'Updated C. Staffer' and record[1] == email and record[2] == '+63 917 123 4567' and record[3] == 'admin'
assert record[4] and record[4] != fixture_photo, 'New photo was not stored'
assert not os.path.exists(os.path.join(MIRROR, fixture_photo)), 'Old photo file was not removed'
new_photo = record[4]
assert subprocess.check_output([PHP, '-r', 'echo password_verify($argv[1], $argv[2]) ? "yes" : "no";', '--',
                                'NewPass!23', record[5]]).decode().strip() == 'yes'
print('PASS edit saves details, role, photo and password together')

# Duplicate identity is rejected.
dupe = opener.open(BASE + '/admin/users.php', urllib.parse.urlencode({
    'edit_user': fixture_id, 'username': 'admin', 'first_name': 'Updated', 'mi': 'C.',
    'last_name': 'Staffer', 'email': email, 'phone': '+63 917 123 4567', 'role': 'admin',
}).encode()).read().decode()
assert 'already used by another account' in dupe
assert subprocess.check_output(
    [MYSQL, '-u', 'root', '-N', '-e', "USE eavs_homestay; SELECT username FROM admins WHERE id=" + fixture_id + ";"]
).decode().strip() == username
print('PASS a duplicate username is refused')

# Removing the photo without uploading keeps a working account.
removed = opener.open(BASE + '/admin/users.php', urllib.parse.urlencode({
    'edit_user': fixture_id, 'username': username, 'first_name': 'Updated', 'mi': 'C.',
    'last_name': 'Staffer', 'email': email, 'phone': '+63 917 123 4567', 'role': 'admin',
    'remove_photo': '1',
}).encode()).read().decode()
assert 'Account updated for' in removed
assert subprocess.check_output(
    [MYSQL, '-u', 'root', '-N', '-e', "USE eavs_homestay; SELECT COALESCE(photo,'') FROM admins WHERE id=" + fixture_id + ";"]
).decode().strip() == ''
assert not os.path.exists(os.path.join(MIRROR, new_photo)), 'Removed photo file is still on disk'
print('PASS removing the photo deletes the stored file')

# Dispatch the fixture and clean up only its files.
subprocess.run([MYSQL, '-u', 'root', '-e', "USE eavs_homestay; DELETE FROM admins WHERE id=" + fixture_id + ";"],
               stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
print('PASS users lifecycle complete and fixture removed')