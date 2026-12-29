"""Сведения о замене из №05 и необязательных №01 и реестра документов КР."""

import re

from check import REPLACE, check, text
from design import DesignFacts, date
from preview import Refusal


# №01 содержит также все заголовки базовой схемы №05; проверяем его отдельно.
SUPPLEMENTS = {
    '01': ('reestr', ('№', 'Вид работы', 'Номер договора', 'УНОМ', 'Рег. номер лифта',
                      'Дата приостановки', 'Причина акта приостановки', 'Дата возобновления',
                      'Даты актов простоя', 'Причина последнего акта простоя')),
    'КР': ('Реестр', ('№ п/п', 'Тип документа', 'Номер договора', 'УНОМ', 'Работы',
                      'Дата составления', 'Номер', 'Статус', 'Дата создания')),
}
DOCUMENT_WORK = re.compile(re.escape(REPLACE) + r' \(подъезд № \d+[а-яёa-z]?, рег\.\s*№ ([^\s,;()]+)\)', re.I)


def day(value):
    try:
        parsed = date(value)
    except Refusal:
        raise Refusal('неверная дата замены') from None
    if parsed and len(parsed) < 10:
        raise Refusal('неполная дата замены')
    return parsed[:10] if parsed else None


def bounded(value, limit):
    if len(value) > limit or re.search(r'://|www\.|mailto:', value, re.I):
        raise Refusal('недопустимый текст в сведениях о замене')
    return value or None


def progress(value):
    if not value:
        return None
    if not re.fullmatch(r'\d+(?:[.,]\d+)?', value):
        raise Refusal('неверный процент выполнения')
    number = float(value.replace(',', '.'))
    if number > 100:
        raise Refusal('неверный процент выполнения')
    return number


def events(pause, reason, resume, downtime, last_reason):
    if pause:
        yield dict(type='pause', date=day(pause), reason=bounded(reason, 300))
    if resume:
        yield dict(type='resume', date=day(resume), reason=None)
    if downtime:
        dates = sorted(day(item.strip()) for item in re.split('[,;]', downtime) if item.strip())
        for index, stamp in enumerate(dates):
            yield dict(type='downtime', date=stamp,
                       reason=bounded(last_reason, 300) if index == len(dates) - 1 else None)


class OperationsFacts(DesignFacts):
    def __init__(self):
        super().__init__()
        self.execution = {}
        self.replacements = {}

    def reader(self, source, header):
        accept = super().reader(source, header)
        if source != '05':
            return accept
        fields = ('Фактический процент выполнения', 'Статус работы (аналитический)')
        if any(header.count(name) != 1 for name in fields):
            raise Refusal('05: не определены колонки выполнения работ')
        percent, status = map(header.index, fields)

        def read(line, row):
            accept(line, row)
            self.execution[line] = text(row[percent]), text(row[status])
        return read

    def for_row(self, contract, row):
        facts = super().for_row(contract, row)
        if row['kind'] == 'replacement':
            line = row['line05']
            start, end, actual, finished, _, first, last = self.data['05'][line]
            percent, status = self.execution[line]
            operations = dict(planStart=day(start), planEnd=day(end), actualStart=day(actual), actualEnd=day(finished),
                              progress=progress(percent), status=bounded(status, 200), firstAct=day(first),
                              lastAct=day(last), events=None, documents=None)
            facts['operations'] = operations
            self.replacements[contract, row['unom'], row['reg']] = operations
        return facts

    def document_targets(self, contract, unom, work):
        if ',' in contract or ';' in contract:
            return []
        # Общий документ применим только целиком, без частичного совпадения списка работ.
        targets = {}
        for item in re.split(r'(?<=\)),\s*', work):
            match = DOCUMENT_WORK.fullmatch(item)
            if not match:
                return []
            key = contract, unom, match[1]
            if key not in self.replacements or key in targets:
                return []
            targets[key] = self.replacements[key]
        return targets.values()

    def read_supplement(self, stream, source):
        field = 'events' if source == '01' else 'documents'
        for operations in self.replacements.values():
            operations[field] = []

        def reader(kind, header):
            if kind != source or (kind == '01' and 'Код этапа' in header):
                raise Refusal('ожидался отчёт ' + source)
            _, columns = SUPPLEMENTS[kind]
            indices = [header.index(name) for name in columns[1:]]
            seen = set()

            def accept(line, row):
                category, contract, unom, work, *values = (text(row[i]) for i in indices)
                if kind == '01':
                    if category.lower() != REPLACE:
                        return
                    key = contract, unom, work
                    if key in seen:
                        raise Refusal('01: повторный ключ замены')
                    seen.add(key)
                    if key in self.replacements:
                        self.replacements[key]['events'].extend(events(*values))
                    return
                targets = self.document_targets(contract, unom, work)
                if not targets:
                    return
                stamp, number, status, created = values
                if not category:
                    raise Refusal('КР: нет типа документа')
                document = dict(type=bounded(category, 300), date=day(stamp), number=bounded(number, 100),
                                status=bounded(status, 100), created=day(created))
                for operations in targets:
                    operations['documents'].append(document)
            return accept

        result = check(stream, reader, SUPPLEMENTS)
        if result['отказ']:
            raise Refusal(source + ': ' + result['отказ'])
