/**
 * Lignes « numéro de série » des formulaires de rapport (atelier et intervention).
 *
 *  - Entrée passe à la ligne suivante et n'envoie JAMAIS le formulaire : une douchette envoie Entrée après chaque code ;
 *  - cliquer dans un champ de numéro le sélectionne : scanner remplace le numéro affiché au lieu de s'y coller ;
 *  - un numéro déjà saisi est signalé tout de suite, et bloque l'envoi tant qu'une des deux lignes n'est pas retirée ;
 *  - « Ajouter un PC », « Retirer », et les numéros trouvés dans le ticket après la première saisie ;
 *  - les lignes saisies restent quand on change de rapport en haut de la fenêtre (atelier, intervention, avec BL).
 *
 * Écouteurs posés une seule fois sur le document : le formulaire est rechargé dans la fenêtre à chaque bascule, et ce
 * fichier avec lui.
 */
(function () {
   'use strict';

   if (window.GlpiRpMateriels) {
      window.GlpiRpMateriels.init();
      return;
   }

   var FIELDS = ['serial', 'marque', 'modele', 'avant'];

   // Compteur des lignes ajoutées : un nom de champ ne resservira jamais, même après un « Retirer ».
   var counter = 1000;

   // Champ de numéro déjà sélectionné par un premier clic.
   var selected = null;

   // Lignes telles que le technicien les a laissées, par ticket, le temps de la page.
   var memory = {};

   function key(value) {
      return String(value || '').replace(/[\s\u0000-\u001f\u007f-\u009f\u200b-\u200f\u2028-\u202f\ufeff]+/g, '').toUpperCase();
   }

   function rowsOf(box) {
      return Array.prototype.slice.call(box.querySelectorAll('.rp-materiels-list > .rp-materiel'));
   }

   function field(row, name) {
      return row.querySelector('.rp-materiel-' + name);
   }

   function serialOf(row) {
      return field(row, 'serial');
   }

   function isEmpty(row) {
      return ['serial', 'marque', 'modele'].every(function (name) {
         return field(row, name).value.trim() === '';
      });
   }

   function enter(row) {
      serialOf(row).focus();
      serialOf(row).select();
   }

   function read(row) {
      var values = {};
      FIELDS.forEach(function (name) { values[name] = field(row, name).value; });
      return values;
   }

   function say(box, text) {
      var status = box.querySelector('.rp-materiels-status');
      if (status) {
         status.textContent = text;
      }
   }

   function dropNote(row) {
      var note = row.querySelector('.rp-materiel-note');
      if (note) {
         note.remove();
      }
   }

   function limitOf(box) {
      return parseInt(box.getAttribute('data-max'), 10) || 100;
   }

   /** Numérote les lignes, dit lesquelles sont obligatoires et signale les doublons. */
   function refresh(box) {
      var required = box.getAttribute('data-required') === '1';
      var seen = {};
      var rows = rowsOf(box);
      var filled = rows.some(function (row) { return !isEmpty(row); });

      rows.forEach(function (row, i) {
         var input = serialOf(row);
         var error = row.querySelector('.rp-materiel-error');
         var rank  = row.querySelector('.rp-materiel-rank');
         var value = key(input.value);
         var text  = '';

         if (rank) {
            rank.textContent = rows.length > 1 ? ' ' + (i + 1) : '';
         }
         // Avec plusieurs lignes, « Marque » et « Retirer » se répètent : le lecteur d'écran dit de quelle ligne il s'agit.
         [[field(row, 'marque'), 'Marque'], [field(row, 'modele'), 'Modèle'],
          [row.querySelector('.rp-materiel-remove'), 'Retirer']].forEach(function (item) {
            if (item[0] && rows.length > 1) {
               item[0].setAttribute('aria-label', item[1] + ', ligne ' + (i + 1));
            } else if (item[0]) {
               item[0].removeAttribute('aria-label');
            }
         });

         // Une ligne laissée vide ne gêne personne : le serveur l'ignore. Il en faut quand même une remplie.
         input.required = required && (!isEmpty(row) || (i === 0 && !filled));

         if (value !== '' && Object.prototype.hasOwnProperty.call(seen, value)) {
            text = 'Ce numéro est déjà à la ligne ' + seen[value] + '. Retirer une des deux lignes.';
         } else if (value !== '') {
            seen[value] = i + 1;
         }
         input.setCustomValidity(text);
         input.classList.toggle('is-invalid', text !== '');
         if (error && error.textContent !== text) {
            error.textContent = text;
            error.hidden = text === '';
         }
      });

      // Un numéro proposé disparaît quand il est dans la liste, et revient si sa ligne est retirée.
      var left = 0;
      box.querySelectorAll('.rp-materiel-suggest').forEach(function (button) {
         button.hidden = Object.prototype.hasOwnProperty.call(seen, key(button.dataset.serial));
         left += button.hidden ? 0 : 1;
      });
      var title = box.querySelector('.rp-materiels-others');
      if (title) {
         title.hidden = left === 0;
      }
   }

   /** Après un geste du technicien : l'écran suit, et les lignes sont gardées pour une bascule de rapport. */
   function changed(box) {
      refresh(box);
      memory[box.getAttribute('data-ticket')] = rowsOf(box).map(read);
      // La carte de Contrôle départ suit la liste, sans connaître ce fichier.
      box.dispatchEvent(new CustomEvent('rp:materiels', { bubbles: true }));
   }

   function newRow(box, values) {
      var model = box.querySelector('template');
      if (!model) {
         return null;
      }
      counter += 1;
      var holder = document.createElement('div');
      holder.innerHTML = model.innerHTML.replace(/__N__/g, String(counter));
      var row = holder.querySelector('.rp-materiel');
      FIELDS.forEach(function (name) {
         field(row, name).value = (values && values[name]) || '';
      });
      box.querySelector('.rp-materiels-list').appendChild(row);
      return row;
   }

   function addRow(box, values) {
      if (rowsOf(box).length >= limitOf(box)) {
         limit(box, limitOf(box) + ' lignes au plus par ticket. Faire un second ticket pour les autres PC.');
         return null;
      }
      var row = newRow(box, values);
      changed(box);
      return row;
   }

   function limit(box, text) {
      var zone = box.querySelector('.rp-materiels-limit');
      if (zone) {
         zone.querySelector('span').textContent = text;
         zone.hidden = text === '';
      }
      say(box, text);
   }

   function removeRow(box, row) {
      var rows = rowsOf(box);
      var i = rows.indexOf(row);
      if (rows.length === 1) {
         // La dernière ligne se vide au lieu de disparaître : il reste toujours un champ où scanner.
         FIELDS.forEach(function (name) { field(row, name).value = ''; });
         dropNote(row);
      } else {
         row.remove();
      }
      changed(box);
      limit(box, '');
      say(box, 'Ligne retirée.');
      var left = rowsOf(box);
      enter(left[Math.min(i, left.length - 1)]);
   }

   /** Remet les lignes laissées par le technicien dans un formulaire qui vient d'être rechargé pour le même ticket. */
   function restore(box) {
      var saved = memory[box.getAttribute('data-ticket')];
      if (!saved) {
         return;
      }
      var list = box.querySelector('.rp-materiels-list');
      var fresh = rowsOf(box);
      saved.forEach(function (values) {
         var match = fresh.filter(function (row) {
            return key(values.serial) !== '' && key(serialOf(row).value) === key(values.serial);
         })[0];
         if (match) {
            fresh.splice(fresh.indexOf(match), 1);
            FIELDS.forEach(function (name) { field(match, name).value = values[name]; });
            list.appendChild(match);
         } else {
            newRow(box, values);
         }
      });
      fresh.forEach(function (row) { row.remove(); });
   }

   function init() {
      document.querySelectorAll('.rp-materiels:not([data-ready])').forEach(function (box) {
         box.setAttribute('data-ready', '1');
         restore(box);
         refresh(box);
      });
   }

   /** Première ligne à corriger d'un formulaire, ou null. */
   function firstWrong(form) {
      return Array.prototype.filter.call(form.querySelectorAll('.rp-materiels-list .rp-materiel-serial'), function (input) {
         return !input.checkValidity();
      })[0] || null;
   }

   document.addEventListener('keydown', function (event) {
      if (event.key !== 'Enter' || event.isComposing) {
         return;
      }
      var input = event.target;
      var row = input && input.closest ? input.closest('.rp-materiel') : null;
      if (!row || input.nodeName !== 'INPUT') {
         return;
      }
      event.preventDefault();
      event.stopPropagation();

      var box = row.closest('.rp-materiels');
      changed(box);

      if (input.classList.contains('rp-materiel-serial')) {
         if (input.validity.customError) {
            input.select();
            return;
         }
         if (key(input.value) === '') {
            return;
         }
      }
      var rows = rowsOf(box);
      var next = rows[rows.indexOf(row) + 1] || addRow(box, null);
      if (next) {
         enter(next);
      } else {
         input.select();
      }
   }, true);

   /*
    * Premier clic (ou toucher) dans un numéro : tout est sélectionné, et le scan remplace. Un second clic place le
    * curseur normalement, pour corriger une lettre. Fait au CLIC et non à la prise de focus : le navigateur replace son
    * curseur en relâchant le bouton, et un champ peut avoir déjà le focus.
    */
   document.addEventListener('click', function (event) {
      var input = event.target;
      if (!input || !input.classList || !input.classList.contains('rp-materiel-serial') || input === selected) {
         return;
      }
      selected = input;
      if (input.selectionStart === input.selectionEnd) {
         input.select();
      }
   });

   document.addEventListener('focusout', function (event) {
      if (event.target === selected) {
         selected = null;
      }
   });

   document.addEventListener('input', function (event) {
      var row = event.target && event.target.closest ? event.target.closest('.rp-materiel') : null;
      if (!row) {
         return;
      }
      if (event.target.classList.contains('rp-materiel-serial')) {
         dropNote(row);
      }
      changed(row.closest('.rp-materiels'));
   });

   document.addEventListener('click', function (event) {
      var button = event.target && event.target.closest ? event.target.closest('button') : null;
      var box = button ? button.closest('.rp-materiels') : null;
      if (!box) {
         return;
      }
      if (button.classList.contains('rp-materiel-add')) {
         var last = rowsOf(box).pop();
         var row = last && isEmpty(last) ? last : addRow(box, null);
         if (row) {
            enter(row);
         }
      } else if (button.classList.contains('rp-materiel-remove')) {
         removeRow(box, button.closest('.rp-materiel'));
      } else if (button.classList.contains('rp-materiel-suggest')) {
         var added = addRow(box, { serial: button.dataset.serial, marque: button.dataset.marque, modele: button.dataset.modele });
         if (added) {
            say(box, 'Ligne ajoutée.');
            enter(added);
         }
      }
   });

   // « Faire signer à distance » passe outre les contrôles du navigateur (la signature n'y est pas demandée) : ceux du
   // matériel se font ici, avant que le bouton n'envoie quoi que ce soit.
   document.addEventListener('click', function (event) {
      var button = event.target && event.target.closest ? event.target.closest('[name="esign_remote"]') : null;
      var wrong = button && button.form ? firstWrong(button.form) : null;
      if (wrong) {
         event.preventDefault();
         event.stopImmediatePropagation();
         wrong.reportValidity();
      }
   }, true);

   window.GlpiRpMateriels = { init: init };
   init();
})();
