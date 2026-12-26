<?php
declare(strict_types=1);
namespace FMonitor2\Otiz;

/** Supplemental rows for one draft/freshness capture, never shared between calls. */
final class MariaDbOtizDraftRows
{
    public array $documents = [];
    public array $meta = [];
    public array $paid = [];
    public array $legacy = [];
    public array $catalog = [];
    public array $observations = [];
    public array $claims = [];
    private MariaDbPremiumInputRows $reader;

    public function __construct(\yii\db\Connection $db, private string $prefix)
    {
        $this->reader = new MariaDbPremiumInputRows($db,$prefix);
    }

    public function load(array $facts, string $date, string $at, ?int $replacementId = null, array $extraTabs = []): void
    {
        $p = $this->prefix; $cases = array_column($facts,'caseId'); $objects = array_column($facts,'id');
        // A correction can move a document into the report even when its original date was later.
        $roots = $this->reader->batches("SELECT installation_case_id,fact_type,id root_id,fact_date,recorded_at FROM `{$p}fm2_pilot_completion_facts` WHERE installation_case_id IN({ids}) AND LEFT(recorded_at,10)<=? ORDER BY id DESC",$cases,[substr($at,0,10)]);
        $selected = array_column($roots, 'root_id');
        $corrections = MariaDbPremiumInputRows::group($this->reader->batches("SELECT root_fact_id,fact_date,recorded_at,version_no,id FROM `{$p}fm2_pilot_completion_fact_corrections` WHERE root_fact_id IN({ids}) AND fact_date<=? AND LEFT(recorded_at,10)<=? ORDER BY version_no DESC,id DESC",$selected,[$date,substr($at,0,10)]),'root_fact_id','root_fact_id');
        foreach ($roots as $row) {
            $case = $row['installation_case_id'];
            $type = $row['fact_type'];
            if (isset($this->documents[$case][$type])) continue;
            $row = array_replace($row, $corrections[$row['root_id']][0] ?? []);
            if ($row['fact_date'] > $date) continue;
            unset($row['installation_case_id'], $row['fact_type']);
            $this->documents[$case][$type] = $row;
        }
        $apps=MariaDbPremiumInputRows::group($this->reader->batches("SELECT installation_case_id,object_id,selected_snapshot_json FROM `{$p}fm2_assignment_order_applications` WHERE installation_case_id IN({ids}) ORDER BY application_sequence DESC",$cases),'installation_case_id');
        $states=array_column($this->reader->batches("SELECT id,process_state FROM `{$p}fm2_installation_cases` WHERE id IN({ids})",$cases),'process_state','id');
        $edits=MariaDbPremiumInputRows::group($this->reader->batches("SELECT object_id,revision,updated_at_utc FROM `{$p}fm2_object_detail_edits` WHERE object_id IN({ids}) ORDER BY revision DESC",$objects),'object_id');
        foreach($facts as$f){$case=$f['caseId'];$object=$f['id'];$snapshot=[];foreach($apps[$case]??[]as$app)if((int)$app['object_id']===(int)$object){$snapshot=json_decode($app['selected_snapshot_json'],true);break;}$edit=$edits[$object][0]??null;$this->meta[$case]=['responsibleName'=>$snapshot['selectedEngineer']['fullName']??null,'objectStatus'=>$states[$case]??null,'change'=>$edit===null?null:'object_details_revision_'.$edit['revision'],'changeDate'=>$edit===null?null:(string)$edit['updated_at_utc']];}
        $this->paid=array_column($this->reader->batches("SELECT x.object_id,COALESCE(SUM(a.amount_cents),0) paid FROM `{$p}fm2_otiz_payment_allocations` a JOIN `{$p}fm2_otiz_recipient_obligations` x ON x.id=a.obligation_id JOIN `{$p}fm2_otiz_payment_facts` p ON p.id=a.payment_id WHERE x.object_id IN({ids}) AND NOT EXISTS(SELECT 1 FROM `{$p}fm2_otiz_payment_reversals` r WHERE r.payment_id=p.id) GROUP BY x.object_id",$objects),'paid','object_id');
        foreach($this->reader->batches("SELECT object_id,source_id FROM `{$p}fm2_otiz_entitlement_claims` WHERE object_id IN({ids}) AND source_kind='checklist' AND entitlement_kind='progress' AND active=1 GROUP BY object_id,source_id",$objects)as$row)$this->legacy[$row['object_id'].'|'.$row['source_id']]=true;
        if($replacementId!==null)$this->claims=MariaDbPremiumInputRows::group($this->reader->batches("SELECT object_id,source_kind,source_id,entitlement_kind FROM `{$p}fm2_otiz_entitlement_claims` WHERE object_id IN({ids}) AND calculation_id=? AND active=1 GROUP BY object_id,source_kind,source_id,entitlement_kind ORDER BY source_kind,source_id",$objects,[$replacementId]),'object_id','object_id');
        $tabs=$extraTabs;
        foreach($facts as$f){foreach($f['sourceEvidence']['progress']['works']??[]as$work)array_push($tabs,...$work['installerTabIds']);foreach($f['sourceEvidence']['progress']['contributions']??[]as$tab=>$weight)$tabs[]=(string)$tab;}
        $this->catalog=MariaDbPremiumInputRows::group($this->reader->batches("SELECT installer_tab_id,fio,position,employment_status,workforce_source,workforce_source_updated_at,delivery_system,dismissal_effective_at,dismissal_time_quality,reconciliation_state,authority_system FROM `{$p}fm2_workforce_catalog` WHERE installer_tab_id IN({ids})",$tabs),'installer_tab_id','installer_tab_id');
        $this->observations=MariaDbPremiumInputRows::group($this->reader->batches("SELECT employee_number,full_name,position,employment_status,authority_system,delivery_system,observed_at,dismissal_effective_at,dismissal_time_quality,reconciliation_state,source_modified_at FROM `{$p}fm2_workforce_observations` WHERE employee_number IN({ids}) ORDER BY id",$tabs),'employee_number','employee_number');
    }

    public function frontiers(array $rights): array
    {
        return array_map('intval',array_column($this->reader->batches("SELECT right_key,claimed_cents FROM `{$this->prefix}fm2_otiz_entitlement_frontiers` WHERE right_key IN({ids})",array_column($rights,'rightKey')),'claimed_cents','right_key'));
    }
}
