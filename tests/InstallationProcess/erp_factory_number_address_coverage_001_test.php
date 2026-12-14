<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/Support/FactoryNumberPreviewFixture.php';
use FMonitor2\InstallationProcess\FactoryNumberMatchApplication;
$app=new FactoryNumberMatchApplication();
foreach(['Москва','г Москва','77']as$region){
 $x=factoryFixture();$x['targets']['houses'][0]['region']=$region;
 $r=$app->preview($x);assertSameValue(1,count(objectResult($r)['candidates']),'equivalent Moscow region codes reuse retained FIAS house: '.$region);
}
foreach(['ул'=>'ул','пр-кт'=>'проспект','пер'=>'переулок','ш'=>'шоссе','б-р'=>'бульвар','наб'=>'набережная','туп'=>'тупик']as$targetType=>$sourceType){
 $x=factoryFixture();$x['targets']['houses'][0]['region']='Москва';$x['targets']['houses'][0]['streetType']=$targetType;
 $x['source']['rows'][0]['rawAddress']='Город Москва, '.$sourceType.' Тестовая, д. 10, корп. 1, стр. 2, подъезд 1а';
 assertSameValue(1,count(objectResult($app->preview($x))['candidates']),'canonical street type aliases '.$targetType);
}
foreach(['вн.тер.г. муниципальный округ Тестовый','внутригородское муниципальное образование Тестовый']as$district){
 $x=factoryFixture();$x['source']['rows'][0]['rawAddress']='123456, Город Москва, '.$district.', ул Тестовая, д. 10, к. 1, стр. 2, подъезд 1а';
 $r=$app->preview($x);assertSameValue(1,count(objectResult($r)['candidates']),'municipal district does not discard an otherwise complete address');assertSameValue($x['source']['rows'][0]['rawAddress'],$r['sourceRows'][0]['rawAddress'],'original address retained');
}
foreach([['Тестовая 1-я','1-я Тестовая'],['Тестова Академика','Академика Тестова'],['Тестова Маршала','Маршала Тестова'],['Берёзовая','Березовая']]as[$target,$source]){
 $x=factoryFixture();$x['targets']['houses'][0]['street']=$target;$x['source']['rows'][0]['rawAddress']='г Москва, ул '.$source.', д 10, корп 1, стр 2, подъезд 1а';assertSameValue(1,count(objectResult($app->preview($x))['candidates']),'street spelling and conventional title order');
}
foreach(['д.10 корпус 1 строение 2, лифт 1.1','д.10, к.1, стр.2, лф 1.1','д.10, к.1, стр.2, секция 2, лифт 1.1']as$tail){
 $x=factoryFixture();$x['source']['rows'][0]['rawAddress']='г Москва, ул Тестовая, '.$tail;$r=$app->preview($x);assertSameValue(1,count(objectResult($r)['candidates']),'house retained for review with combined markers/section');assertSameValue(false,objectResult($r)['status']==='qualified_unique','section/lift never proves entrance identity');
}
foreach(['Московская область','50']as$region){$x=factoryFixture();$x['targets']['houses'][0]['region']=$region;assertSameValue([],objectResult($app->preview($x))['candidates'],'Moscow region never collapsed into federal city');}
$x=factoryFixture();$x['targets']['houses'][0]['streetType']='проезд';assertSameValue([],objectResult($app->preview($x))['candidates'],'street and passage remain distinct');
foreach(['Московская область, г Одинцово','Республика Дагестан','Город Санкт-Петербург, ул Тестовая','г. Казань, объект без адреса']as$raw)assertSameValue('outside_moscow',FMonitor2\InstallationProcess\FactoryNumberMoscowScope::classify($raw),'explicit other region outside scope');
foreach(['ул Московская, д 10','Москва, Московская область','Московская область, г Москва','ЖК без адреса']as$raw)assertSameValue('unknown',FMonitor2\InstallationProcess\FactoryNumberMoscowScope::classify($raw),'unknown or contradictory geography stays reviewable');
foreach(['Город Москва, г Зеленоград, корпус 158','г.Москва, п Московский, г Московский','Москва г., ул Тестовая']as$raw)assertSameValue('moscow',FMonitor2\InstallationProcess\FactoryNumberMoscowScope::classify($raw),'Moscow subordinate localities retained');
echo "ERP-FACTORY-ADDRESS-COVERAGE PASS\n";
