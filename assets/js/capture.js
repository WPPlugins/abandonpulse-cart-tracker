/* AbandonPulse: sends the shopper's email address as soon as they type it at checkout.
 * Works with the classic checkout (#billing_email) and the block checkout (#email). */
( function () {
    'use strict';
    var cfg = window.abandonPulseCfg || {};
    if ( ! cfg.ajaxUrl ) { return; }

    var lastKey = '';

    function isEmail( v ) { return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( v ); }
    function consentValue() {
        if ( cfg.mode !== 'checkbox' ) { return '1'; }
        var box = document.getElementById( 'abandonpulse-consent' );
        return box && box.checked ? '1' : '0';
    }

    function send( email ) {
        email = ( email || '' ).trim();
        if ( ! isEmail( email ) ) { return; }
        var consent = consentValue();
        var key = email + '|' + consent;
        if ( key === lastKey ) { return; }
        lastKey = key;
        var body = 'action=abandonpulse_capture_email'
            + '&nonce=' + encodeURIComponent( cfg.nonce )
            + '&email=' + encodeURIComponent( email )
            + '&consent=' + encodeURIComponent( consent );
        fetch( cfg.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body
        } ).catch( function () {} );
    }

    function findField() {
        return document.getElementById( 'billing_email' ) || document.getElementById( 'email' );
    }

    function decorate( input ) {
        if ( input.getAttribute( 'data-abandonpulse' ) ) { return; }
        input.setAttribute( 'data-abandonpulse', '1' );

        var note = document.createElement( 'div' );
        note.className = 'abandonpulse-note';
        note.style.cssText = 'font-size:12px;opacity:.75;margin:6px 0;';

        if ( cfg.mode === 'checkbox' ) {
            var label = document.createElement( 'label' );
            var box = document.createElement( 'input' );
            box.type = 'checkbox';
            box.id = 'abandonpulse-consent';
            box.style.marginRight = '6px';
            label.appendChild( box );
            label.appendChild( document.createTextNode( cfg.label || '' ) );
            note.appendChild( label );
            box.addEventListener( 'change', function () { send( input.value ); } );
        } else {
            note.textContent = cfg.notice || '';
        }

        var anchor = input.closest( '.form-row' ) || input.parentNode;
        if ( anchor && anchor.parentNode ) {
            anchor.parentNode.insertBefore( note, anchor.nextSibling );
        }

        input.addEventListener( 'blur', function () { send( input.value ); } );
        input.addEventListener( 'change', function () { send( input.value ); } );
        if ( input.value ) { send( input.value ); }
    }

    function scan() {
        var field = findField();
        if ( field ) { decorate( field ); }
    }

    scan();
    // The block checkout renders after load, so keep looking for the field.
    if ( window.MutationObserver ) {
        new MutationObserver( scan ).observe( document.body, { childList: true, subtree: true } );
    }
} )();
