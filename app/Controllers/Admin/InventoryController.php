<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Database, Request, Response, Session};

class InventoryController
{
    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('inventory.view');
        $tenantId=$request->get('tenant')->id(); $db=Database::getInstance();
        $items=$db->select("SELECT * FROM equipment_inventory WHERE tenant_id=? AND is_active=1 ORDER BY category,item_name",[$tenantId]);
        $events=$db->select("SELECT ev.*,i.item_name,u.name AS actor_name FROM equipment_inventory_events ev JOIN equipment_inventory i ON i.id=ev.inventory_id LEFT JOIN users u ON u.id=ev.user_id WHERE ev.tenant_id=? ORDER BY ev.id DESC LIMIT 30",[$tenantId]);
        $summary=$db->selectOne("SELECT COUNT(*) AS items,COALESCE(SUM(quantity_total),0) AS total_units,COALESCE(SUM(quantity_assigned),0) AS assigned_units,COALESCE(SUM(quantity_total-quantity_assigned <= reorder_level),0) AS low_stock FROM equipment_inventory WHERE tenant_id=? AND is_active=1",[$tenantId])??[];
        return $this->layout($response,$request,'admin/inventory/index',['title'=>'Equipment Inventory','items'=>$items,'events'=>$events,'summary'=>$summary]);
    }
    public function store(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('inventory.manage'); $tenantId=$request->get('tenant')->id(); $db=Database::getInstance();
        $name=mb_substr(trim((string)$request->input('item_name','')),0,150); $category=mb_substr(trim((string)$request->input('category','')),0,80);
        $tag=mb_substr(trim((string)$request->input('asset_tag','')),0,80)?:null; $qty=max(0,(int)$request->input('quantity_total',0)); $reorder=max(0,(int)$request->input('reorder_level',0));
        $condition=(string)$request->input('condition_status','good');
        if($name===''||$category===''||!in_array($condition,['good','fair','needs_repair','damaged'],true)){Session::flash('error','Enter an item name, category, and valid condition.');return $response->redirect('/inventory');}
        if($tag&&$db->scalar('SELECT id FROM equipment_inventory WHERE tenant_id=? AND asset_tag=? LIMIT 1',[$tenantId,$tag])){Session::flash('error','That asset tag is already in use.');return $response->redirect('/inventory');}
        $db->transaction(function (Database $db) use ($tenantId,$name,$category,$tag,$qty,$reorder,$condition,$request): void {
            $id=$db->insert("INSERT INTO equipment_inventory (tenant_id,item_name,category,asset_tag,quantity_total,reorder_level,condition_status,storage_location,notes) VALUES (?,?,?,?,?,?,?,?,?)",[$tenantId,$name,$category,$tag,$qty,$reorder,$condition,mb_substr(trim((string)$request->input('storage_location','')),0,150)?:null,mb_substr(trim((string)$request->input('notes','')),0,2000)?:null]);
            if($qty>0)$db->insert("INSERT INTO equipment_inventory_events (tenant_id,inventory_id,user_id,action,quantity,notes) VALUES (?,?,?,'received',?,?)",[$tenantId,$id,Session::userId(),$qty,'Initial stock']);
        });
        Session::flash('success','Inventory item added.');return $response->redirect('/inventory');
    }
    public function movement(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('inventory.manage'); $tenantId=$request->get('tenant')->id();$db=Database::getInstance();
        $id=(int)$request->route('id');$action=(string)$request->input('action','');$qty=(int)$request->input('quantity',0);
        $assignee=mb_substr(trim((string)$request->input('assigned_to','')),0,150)?:null;
        if($qty<1||!in_array($action,['issued','returned','received','adjusted'],true)||($action==='issued'&&!$assignee)){Session::flash('error','Choose a valid item, action, and quantity; issues require an assignee.');return $response->redirect('/inventory');}
        try {
            $db->transaction(function (Database $db) use ($id,$tenantId,$qty,$action,$assignee,$request): void {
                $item=$db->selectOne('SELECT * FROM equipment_inventory WHERE id=? AND tenant_id=? AND is_active=1 FOR UPDATE',[$id,$tenantId]);
                if(!$item) throw new \DomainException('Inventory item not found.');
                $available=(int)$item['quantity_total']-(int)$item['quantity_assigned'];$assigned=(int)$item['quantity_assigned'];$total=(int)$item['quantity_total'];
                if($action==='issued'){if($qty>$available)throw new \DomainException('There is not enough stock available.');$assigned+=$qty;}
                elseif($action==='returned'){if($qty>$assigned)throw new \DomainException('Return quantity exceeds assigned stock.');$assigned-=$qty;}
                elseif($action==='received'){$total+=$qty;}
                else{if($qty>$available)throw new \DomainException('Adjustment cannot exceed available stock.');$total-=$qty;}
                $db->statement('UPDATE equipment_inventory SET quantity_total=?,quantity_assigned=?,updated_at=NOW() WHERE id=? AND tenant_id=?',[$total,$assigned,$id,$tenantId]);
                $db->insert('INSERT INTO equipment_inventory_events (tenant_id,inventory_id,user_id,action,quantity,assigned_to,notes) VALUES (?,?,?,?,?,?,?)',[$tenantId,$id,Session::userId(),$action,$qty,$assignee,mb_substr(trim((string)$request->input('notes','')),0,500)?:null]);
            });
        } catch (\DomainException $e) { Session::flash('error',$e->getMessage()); return $response->redirect('/inventory'); }
        Session::flash('success','Inventory movement recorded.');return $response->redirect('/inventory');
    }
    private function layout(Response $res,Request $req,string $view,array $data):Response
    {
        $context=['locale'=>$req->get('locale','en'),'isRtl'=>$req->get('is_rtl',false),'tenant'=>$req->get('tenant'),'user'=>$req->get('user'),'gate'=>$req->get('gate')];
        ob_start();extract(array_merge($data,$context));$f=base_path("app/Views/{$view}.php");if(file_exists($f))include $f;$content=ob_get_clean();
        return $res->view('layouts/app',array_merge($data,$context,['content'=>$content]));
    }
}
