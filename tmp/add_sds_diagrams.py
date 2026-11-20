from zipfile import ZipFile, ZIP_DEFLATED
from xml.etree import ElementTree as ET
from pathlib import Path
source=Path('docs/WMS_Software_Design_Specification_Updated.docx')
p=Path('docs/WMS_Software_Design_Specification_Final.docx')
W='http://schemas.openxmlformats.org/wordprocessingml/2006/main'; ET.register_namespace('w',W)
q=lambda s:f'{{{W}}}{s}'
with ZipFile(source) as z: files={i.filename:z.read(i.filename) for i in z.infolist()}
root=ET.fromstring(files['word/document.xml']); body=root.find(q('body'))
# Correct the simplified ERD note so it does not imply undeclared task FKs.
for para in body.findall('.//'+q('p')):
    s=''.join(t.text or '' for t in para.iter(q('t')))
    if 'This is a principal-entity ERD' in s or 'This ERD is a principal-entity' in s:
        for c in list(para): para.remove(c)
        r=ET.SubElement(para,q('r')); t=ET.SubElement(r,q('t'))
        t.text='This principal-entity map is a summary. collection_tasks.schedule_id and route_stop_id have no declared foreign keys in schema.sql. The complete DDL remains authoritative.'
        break
items=[
('12.8 Interaction diagrams and schema key catalogue','Heading2'),
('Payment callback sequence','Heading3'),
('Customer        WMS/API        Provider        Callback        Database','Diagram'),
('   |                |               |               |               |','Diagram'),
('   |-- initiate ---->|-- request --->|               |               |','Diagram'),
('   |                |               |-- result ---->|               |','Diagram'),
('   |                |               |               |-- validate --->|','Diagram'),
('   |                |               |               |-- atomic post ->|','Diagram'),
('   |                |               |<-- acknowledge|               |','Diagram'),
('Validation, signature and acknowledgement details are provider-specific and require contract confirmation.','Normal'),
('Field synchronization sequence','Heading3'),
('Worker          PWA          IndexedDB       Service Worker       WMS','Diagram'),
('  |              |                |                 |              |','Diagram'),
('  |-- action ---->|                |                 |              |','Diagram'),
('  |              |-- offline save>|                 |              |','Diagram'),
('  |              |                |<-- reconnect ---|              |','Diagram'),
('  |              |-- replay batch ------------------------------->|','Diagram'),
('  |              |                |                 |  authorize/apply','Diagram'),
('  |              |<-- per-item acknowledgement -------------------|','Diagram'),
('  |              |-- clear acknowledged queue items --------------|','Diagram'),
('API authentication sequence','Heading3'),
('Client          Router        Auth middleware    Controller       Service/DB','Diagram'),
('  |-- bearer ---->|                 |                 |                 |','Diagram'),
('  |               |-- token ------->|                 |                 |','Diagram'),
('  |               |                 |-- tenant/scope ->|                 |','Diagram'),
('  |               |                 |                 |-- scoped call -->|','Diagram'),
('  |               |                 |                 |<-- result -------|','Diagram'),
('  |<-- JSON/error-|                 |                 |                 |','Diagram'),
('Webhook delivery sequence','Heading3'),
('Service        Delivery queue    Cron worker     Receiver          Admin','Diagram'),
('   |                 |                |              |                |','Diagram'),
('   |-- enqueue event>|                |              |                |','Diagram'),
('   |                 |<-- claim batch-|              |                |','Diagram'),
('   |                 |                |-- signed POST>|                |','Diagram'),
('   |                 |                |<-- HTTP result|                |','Diagram'),
('   |                 |<-- save/retry--|              |                |','Diagram'),
('   |                 |                |              |<-- inspect ----|','Diagram'),
('Compact schema key/relationship catalogue (exact names from database/schema.sql)','Heading3'),
('tenants: PK id; UQ uq_tenants_uuid(uuid), uq_tenants_slug(slug), uq_tenants_domain(domain).','Normal'),
('users: PK id; UQ uq_user_uuid(uuid), uq_user_tenant_email(tenant_id,email), uq_user_tenant_phone(tenant_id,phone); FKs fk_users_tenant -> tenants.id, fk_users_role -> roles.id.','Normal'),
('customers: PK id; UQ uq_cust_uuid(uuid), uq_cust_tenant_phone(tenant_id,phone); FKs fk_cust_tenant -> tenants.id, fk_cust_user -> users.id.','Normal'),
('invoices: PK id; UQ uq_inv_uuid(uuid), uq_inv_tenant_number(tenant_id,invoice_number); FKs fk_inv_tenant -> tenants.id, fk_inv_customer -> customers.id. invoice_items FK fk_ii_invoice -> invoices.id.','Normal'),
('payments: PK id; UQ uq_pay_uuid(uuid), uq_pay_provider_ref(tenant_id,provider,provider_ref); FKs fk_pay_tenant -> tenants.id, fk_pay_customer -> customers.id, fk_pay_invoice -> invoices.id (nullable, ON DELETE SET NULL).','Normal'),
('routes: FKs fk_routes_tenant -> tenants.id, fk_routes_zone -> zones.id, fk_routes_vehicle -> vehicles.id, fk_routes_driver -> drivers.id. schedules: FKs fk_sched_tenant -> tenants.id, fk_sched_route -> routes.id.','Normal'),
('collection_tasks: declared FKs fk_ct_tenant -> tenants.id and fk_ct_location -> service_locations.id. schedule_id and route_stop_id have no declared FKs in this table definition.','Normal'),
('wallets: UQ uq_wallet_customer(tenant_id,customer_id,currency_code); FKs fk_wallet_customer -> customers.id, fk_wallet_tenant -> tenants.id. wallet_ledger FK fk_wl_wallet -> wallets.id.','Normal'),
('webhooks: FK fk_wh_tenant -> tenants.id. webhook_deliveries: FKs fk_wd_webhook -> webhooks.id, fk_wd_tenant -> tenants.id.','Normal'),
('This is a selected key catalogue, not a full data dictionary. All table definitions, fields, indexes and constraints are in database/schema.sql and migrations 0001-0012.','Normal')]
for value,role in items:
    para=ET.Element(q('p'))
    if role.startswith('Heading'):
        pp=ET.SubElement(para,q('pPr')); st=ET.SubElement(pp,q('pStyle')); st.set(q('val'),role)
    run=ET.SubElement(para,q('r'))
    if role=='Diagram':
        rp=ET.SubElement(run,q('rPr')); fonts=ET.SubElement(rp,q('rFonts')); fonts.set(q('ascii'),'Consolas'); fonts.set(q('hAnsi'),'Consolas')
        size=ET.SubElement(rp,q('sz')); size.set(q('val'),'17')
    t=ET.SubElement(run,q('t')); t.text=value
    body.insert(len(body)-1,para)
files['word/document.xml']=ET.tostring(root,encoding='utf-8',xml_declaration=True)
with ZipFile(p,'w',ZIP_DEFLATED) as z:
    for name,data in files.items(): z.writestr(name,data)
print(p.resolve())
