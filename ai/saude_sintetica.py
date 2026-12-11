"""Laboratório sintético: segmentação de padrões artificiais, sem validade clínica.
Gera matrizes e máscaras reprodutíveis; não usa fotos de animais nem temperaturas reais.
"""
import argparse
import json
from pathlib import Path
import sys
import numpy as np
from PIL import Image

ROOT = Path(__file__).resolve().parents[1]
DATA = ROOT / 'storage' / 'saude_sintetica'
MODEL = ROOT / 'ai' / 'models' / 'saude_sintetica'
KINDS = ('ferida', 'termica')
SIZE = 96

def generate(seed, kind, positive):
    rng = np.random.default_rng(seed)
    y, x = np.mgrid[:SIZE, :SIZE] / SIZE
    cx, cy = rng.uniform(.25, .75, 2)
    rx, ry = rng.uniform(.08, .23, 2)
    d = ((x-cx)/rx)**2 + ((y-cy)/ry)**2
    irregular = .12*np.sin(x*60+seed)+.12*np.cos(y*47)
    mask = (d+irregular < 1) if positive else np.zeros((SIZE,SIZE),bool)
    noise = rng.normal(0,.025,(SIZE,SIZE))
    if kind == 'ferida':
        shade = rng.uniform(.3,.8) + .04*np.sin(x*rng.uniform(20,100)) + noise
        base = np.stack([shade*.95,shade*.85,shade*.7],-1)
        # Variações benignas de pigmentação presentes nas duas classes.
        spot = ((x-.15)**2+(y-.2)**2)<rng.uniform(.002,.02)
        base[spot]*=.55
        lesion=np.stack([.55+noise,.13+noise,.16+noise],-1)
        base[mask]=lesion[mask]
    else:
        field=.25+.18*np.sin(x*3)+.07*np.cos(y*5)+noise
        if positive: field[mask]=.85+noise[mask]
        # Paleta fixa de intensidade sintética: não corresponde a graus Celsius.
        base=np.stack([field,np.maximum(0,field-.45)*1.8,1-field],-1)
    return (np.clip(base,0,1)*255).astype('uint8'), mask.astype('uint8')

def features(image):
    rgb=image.astype(np.float64).reshape(-1,3)/255
    return np.column_stack([np.ones(len(rgb)),rgb,rgb**2,rgb[:,0]-rgb[:,1],rgb[:,0]-rgb[:,2]])

def predict(image, weights):
    z=np.clip(features(image)@weights,-30,30)
    return (1/(1+np.exp(-z))).reshape(image.shape[:2])

def regions(prob):
    mask=prob>=.5
    ys,xs=np.where(mask)
    # Área mínima fixa definida antes de avaliar o conjunto de teste.
    detected=len(xs)>=20
    return detected, ([int(xs.min()),int(ys.min()),int(xs.max()+1),int(ys.max()+1)] if detected else None), mask

def train():
    DATA.mkdir(parents=True,exist_ok=True);MODEL.mkdir(parents=True,exist_ok=True)
    report={'version':'synthetic-v1','scope':'Recortes procedurais; sem imagens reais, sem validade clínica.', 'split':'Seeds independentes por imagem; mesma família de gerador.', 'models':{}}
    manifest=[]
    for kind in KINDS:
        splits={}
        for split,n,offset in [('treino',120,10000),('validacao',40,20000),('teste',40,30000)]:
            folder=DATA/kind/split;folder.mkdir(parents=True,exist_ok=True)
            items=[]
            for i in range(n):
                img,mask=generate(offset+i,kind,i%2==1)
                Image.fromarray(img).save(folder/f'{i:03}.png')
                Image.fromarray(mask*255).save(folder/f'{i:03}_mask.png')
                items.append((img,mask))
                manifest.append({'kind':kind,'split':split,'index':i,'seed':offset+i,'positive':bool(i%2),'image':f'{kind}/{split}/{i:03}.png','mask':f'{kind}/{split}/{i:03}_mask.png'})
            splits[split]=items
        rng=np.random.default_rng(42);xx=[];yy=[]
        for img,mask in splits['treino']:
            ix=rng.choice(SIZE*SIZE,160,replace=False);xx.append(features(img)[ix]);yy.append(mask.reshape(-1)[ix])
        X=np.concatenate(xx);Y=np.concatenate(yy);w=np.zeros(X.shape[1]);weight=np.where(Y==1,5.,1.)
        for _ in range(500):
            p=1/(1+np.exp(-np.clip(X@w,-30,30)))
            w-=.8*(X.T@((p-Y)*weight)/len(Y)+.0001*w)
        np.savez(MODEL/f'{kind}.npz',weights=w)
        scores={}
        for split in ('validacao','teste'):
            tp=fp=tn=fn=inter=union=0
            for img,mask in splits[split]:
                detected,box,pred=regions(predict(img,w));truth=bool(mask.any())
                tp+=int(detected and truth);fp+=int(detected and not truth);tn+=int(not detected and not truth);fn+=int(not detected and truth)
                inter+=int((pred & mask.astype(bool)).sum());union+=int((pred | mask.astype(bool)).sum())
            scores[split]={'true_positive':tp,'false_positive':fp,'true_negative':tn,'false_negative':fn,'pixel_iou':inter/max(union,1)}
        report['models'][kind]=scores
    (DATA/'manifest.json').write_text(json.dumps(manifest,indent=2),encoding='utf-8')
    (MODEL/'report.json').write_text(json.dumps(report,indent=2,ensure_ascii=False),encoding='utf-8')
    print(json.dumps(report,ensure_ascii=False))

def infer(kind,index):
    if kind not in KINDS or not 0<=index<40: raise ValueError('Exemplo inválido')
    path=DATA/kind/'teste'/f'{index:03}.png'
    img=np.asarray(Image.open(path).convert('RGB'))
    w=np.load(MODEL/f'{kind}.npz',allow_pickle=False)['weights']
    detected,box,mask=regions(predict(img,w))
    return {'simulacao':True,'modelo':'synthetic-v1','tipo':kind,'detectado':detected,'caixa':box,'largura':SIZE,'altura':SIZE,'area_pixels':int(mask.sum()),'aviso':'Padrão artificial. Não representa diagnóstico ou temperatura medida.'}

if __name__=='__main__':
    if hasattr(sys.stdout, 'reconfigure'):
        sys.stdout.reconfigure(encoding='utf-8')
    parser=argparse.ArgumentParser();parser.add_argument('action',choices=['train','infer']);parser.add_argument('--kind',choices=KINDS);parser.add_argument('--index',type=int,default=0);args=parser.parse_args()
    if args.action=='train':train()
    else:print(json.dumps(infer(args.kind,args.index),ensure_ascii=False))
