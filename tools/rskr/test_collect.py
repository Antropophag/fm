import json
import tempfile
import unittest
from datetime import datetime, timedelta, timezone
from pathlib import Path
from unittest.mock import patch
from zipfile import ZipFile

from openpyxl import Workbook
from check import DESIGN, REPLACE, SCHEMAS
from collect import collect, validate, save, KEYS


class CollectionTest(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.root = Path(tmp.name).resolve()
        self.config = dict(period='Договор 2035', contractor={k: 'Example' for k in KEYS},
                           minimum={k: 2 for k in KEYS})
        save(self.root / 'parameters.json', self.config)
        self.start = datetime.now(timezone.utc) - timedelta(minutes=5)

    def book(self, key, company='Example', more=False):
        sheet, columns = SCHEMAS[KEYS[key]]
        book = Workbook()
        book.active.title = sheet
        for row in [['Подрядчик:', company], ['Периоды договоров:', self.config['period']],
                    ['Виды работ:', 'Выбраны все'], columns, [1, DESIGN], [2, REPLACE]]:
            book.active.append(row)
        if more:
            book.active.append([3, REPLACE])
        path = self.root / (key + '.xlsx')
        book.save(path)
        path.chmod(0o600)
        return path

    def test_collection_and_repeat(self):
        for i, key in enumerate(KEYS):
            self.book(key)
            save(self.root / (key + '.job'), dict(taskId='test', time=(self.start + timedelta(minutes=i)).isoformat()))
        with patch('collect.subprocess.run') as start:
            self.assertEqual('collected', collect(self.root))
            receipt = json.loads((self.root / 'complete.json').read_bytes())
            self.assertEqual(self.start.isoformat(timespec='seconds'), receipt['snapshot'])
            self.assertEqual('unchanged', collect(self.root))
            start.assert_called_once()
            self.book('08', more=True)
            with self.assertRaises(ValueError):
                collect(self.root)
            (self.root / 'complete.json').unlink()
            with self.assertRaises(ValueError):
                collect(self.root)
            self.assertFalse((self.root / 'complete.json').exists())

    def test_no_retry_unknown_or_expired(self):
        job = self.root / '05.job'
        with patch('collect.subprocess.run') as start:
            for entry in [{'time':self.start.isoformat()}, {'taskId':'test','time':(self.start-timedelta(hours=3)).isoformat()}]:
                save(job, entry)
                with self.assertRaises(ValueError):
                    collect(self.root)
            start.assert_not_called()

    def test_reject_foreign_incomplete_embedded_or_unsafe(self):
        path = self.book('05','Other')
        with self.assertRaises(ValueError):
            validate(self.root,'05',path)
        path = self.book('05')
        path.chmod(0o644)
        with self.assertRaises(ValueError):
            validate(self.root,'05',path)
        path.chmod(0o600)
        self.config['minimum']['05'] = 3
        save(self.root/'parameters.json',self.config)
        with self.assertRaises(ValueError):
            validate(self.root,'05',path)
        path = self.book('05',more=True)
        with ZipFile(path,'a') as archive:
            archive.writestr('attachment.pdf',b'not a report')
        with self.assertRaises(ValueError):
            validate(self.root,'05',path)
